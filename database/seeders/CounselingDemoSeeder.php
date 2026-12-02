<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PointCategory;
use App\Enums\PointSeverity;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\ClassCleanlinessAward;
use App\Models\ClassCleanlinessScore;
use App\Models\Classroom;
use App\Models\CounselingSession;
use App\Models\DisciplineFollowup;
use App\Models\Enrollment;
use App\Models\GuardianSummons;
use App\Models\PointRule;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\Behavior\AchievementService;
use App\Services\Behavior\BehaviorRecordService;
use App\Services\Behavior\CleanlinessService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data demo Catatan Konseling, Surat Panggilan, Prestasi Siswa & Kebersihan Kelas untuk akun BK (env DEMO_COUNSELOR, bawaan bk.uji).
 * Idempoten; menolak jalan di produksi.
 */
class CounselingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('CounselingDemoSeeder dilarang berjalan di produksi.');
        }

        $counselor = User::query()->where('username', (string) config('sekolah.demo.counselor'))->firstOrFail();
        $year = AcademicYear::query()->where('is_active', true)->firstOrFail();
        $students = Enrollment::query()->where('academic_year_id', $year->id)->orderBy('id')->limit(8)->pluck('student_id');
        $now = CarbonImmutable::now('Asia/Makassar');

        $plans = [
            ['individual', 'discipline', 'Sering terlambat masuk kelas pada jam pertama selama dua minggu.', 'Menggali penyebab: membantu orang tua berjualan pagi. Disepakati berangkat 15 menit lebih awal.', 'Pantau kehadiran 2 minggu', 'open'],
            ['individual', 'study', 'Nilai ulangan matematika menurun dan kurang fokus di kelas.', 'Konseling cara belajar dan pembagian waktu belajar di rumah.', 'Koordinasi dengan guru mapel', 'open'],
            ['group', 'social', 'Kurang akur dengan teman sekelompok saat tugas kelompok.', 'Konseling kelompok tentang kerja sama dan komunikasi.', null, 'closed'],
            ['guardian', 'personal', 'Siswa tampak murung setelah pindah rumah.', 'Pertemuan dengan ibu siswa; disepakati pendampingan di rumah dan sekolah.', 'Konseling lanjutan pekan depan', 'open'],
            ['individual', 'career', 'Bingung memilih sekolah lanjutan.', 'Pengenalan pilihan MTs dan pesantren terdekat beserta minatnya.', null, 'closed'],
            ['home_visit', 'discipline', 'Tidak masuk 4 hari tanpa keterangan.', 'Kunjungan rumah: siswa membantu merawat kakek yang sakit. Diberi izin dan tugas susulan.', 'Pastikan kembali sekolah Senin', 'open'],
        ];
        foreach ($plans as $i => [$kind, $category, $problem, $action, $followUp, $status]) {
            $studentId = $students[$i % max(1, $students->count())] ?? null;
            if ($studentId === null) {
                return;
            }
            CounselingSession::query()->firstOrCreate(
                ['student_id' => $studentId, 'problem' => $problem],
                [
                    'academic_year_id' => $year->id, 'counselor_id' => $counselor->id,
                    'session_date' => $now->subDays(3 + $i * 4)->toDateString(), 'kind' => $kind, 'category' => $category,
                    'action' => $action, 'follow_up' => $followUp, 'follow_up_on' => $followUp ? $now->addDays(7)->toDateString() : null, 'status' => $status,
                ],
            );
        }

        // Satu catatan untuk siswa rombel perwalian guru demo, agar akses lihat wali kelas bisa dicoba.
        $homeroomStudent = Enrollment::query()
            ->whereHas('classroom', fn ($q) => $q->whereHas('homeroomTeacher', fn ($t) => $t->where('username', 'pratinjau.guru')))
            ->where('academic_year_id', $year->id)->orderBy('id')->value('student_id');
        if ($homeroomStudent !== null) {
            CounselingSession::query()->firstOrCreate(
                ['student_id' => $homeroomStudent, 'problem' => 'Sering menyendiri saat istirahat dan enggan bermain bersama teman.'],
                [
                    'academic_year_id' => $year->id, 'counselor_id' => $counselor->id, 'session_date' => $now->subDays(2)->toDateString(),
                    'kind' => 'individual', 'category' => 'social', 'action' => 'Konseling individu; siswa diajak bergabung kegiatan kelompok kelas.',
                    'follow_up' => 'Wali kelas memantau interaksi saat istirahat', 'follow_up_on' => $now->addDays(7)->toDateString(), 'status' => 'open',
                ],
            );
        }

        $openFollowups = DisciplineFollowup::query()->where('status', 'open')->orderBy('id');
        $followupStudentId = (clone $openFollowups)->value('student_id');
        $followupId = (clone $openFollowups)->value('id');
        $targets = array_filter([
            [$followupStudentId ?? $students[0], $followupId, 'Pembinaan kedisiplinan siswa'],
            [$students[1] ?? null, null, 'Konsultasi perkembangan belajar siswa'],
        ], fn (array $t): bool => $t[0] !== null);
        foreach ($targets as $i => [$studentId, $followupId, $subject]) {
            GuardianSummons::query()->firstOrCreate(
                ['letter_number' => sprintf('%03d/BK/MI/%d', $i + 1, $now->year)],
                [
                    'student_id' => $studentId, 'discipline_followup_id' => $followupId, 'subject' => $subject,
                    'meeting_at' => $now->addDays(3 + $i)->setTime(9, 0), 'place' => 'Ruang Bimbingan Konseling',
                    'issued_by' => $counselor->id,
                ],
            );
        }

        $this->seedAchievements($counselor, $students->all(), $now);
        $this->seedCleanliness($counselor, $year->id, $now);
        $this->seedSeverityViolations($counselor, $year, $students->all(), $now);
    }

    /**
     * Prestasi siswa lewat service agar poin PRS-* ikut tercatat.
     *
     * @param  array<int, mixed>  $students
     */
    private function seedAchievements(User $counselor, array $students, CarbonImmutable $now): void
    {
        $service = app(AchievementService::class);
        $items = [
            ['Lomba Tartil Al-Qur\'an', 'KEC', '1', 'KKMI Kecamatan', 10],
            ['Olimpiade Matematika', 'KAB', '2', 'Dinas Pendidikan Kabupaten', 20],
            ['Lomba Kaligrafi', 'SKL', '1', 'Panitia Class Meeting', 5],
            ['Pidato Bahasa Arab', 'PROV', '3', 'Kanwil Kemenag Provinsi', 30],
            ['Cerdas Cermat Agama', 'KEC', 'P', 'KKMI Kecamatan', 40],
            ['Lomba Adzan', 'SKL', '2', 'Panitia Peringatan Maulid', 50],
        ];
        foreach ($items as $i => [$title, $level, $rank, $organizer, $daysAgo]) {
            $studentId = $students[$i % max(1, count($students))] ?? null;
            if ($studentId === null || StudentAchievement::query()->where(['student_id' => $studentId, 'title' => $title])->exists()) {
                continue;
            }
            $service->create($counselor, [
                'student_id' => (int) $studentId, 'title' => $title, 'level' => $level, 'rank' => $rank,
                'organizer' => $organizer, 'achieved_on' => $now->subDays($daysAgo)->toDateString(), 'note' => null,
            ], null);
        }
    }

    /** Nilai kebersihan harian MI (hari sekolah) bulan lalu & bulan ini, plus poin kelompok bulan lalu. */
    private function seedCleanliness(User $counselor, int $yearId, CarbonImmutable $now): void
    {
        $classrooms = Classroom::query()->where('academic_year_id', $yearId)->where('unit_id', 1)->orderBy('id')->get();
        if ($classrooms->isEmpty()) {
            return;
        }
        $service = app(CleanlinessService::class);
        $day = $now->subMonthNoOverflow()->startOfMonth();
        while ($day->lessThanOrEqualTo($now->startOfDay())) {
            if ($day->isWeekday() && ! ClassCleanlinessScore::query()->whereDate('scored_on', $day->toDateString())->exists()) {
                $rows = $classrooms->values()->map(function (Classroom $c, int $i) use ($day): array {
                    $base = 24 - $i; // kelas awal cenderung lebih bersih, agar peringkat terlihat
                    $v = fn (int $k): int => max(10, min(25, $base - (($day->day * 7 + $i * 3 + $k) % 5)));

                    return ['classroom_id' => $c->id, 'floor' => $v(1), 'trash' => $v(2), 'shelf' => $v(3), 'arrangement' => $v(4), 'note' => null];
                })->all();
                $service->saveDay($counselor, $day->toDateString(), array_values($rows));
            }
            $day = $day->addDay();
        }

        $period = $now->subMonthNoOverflow()->format('Y-m');
        $ranking = $service->ranking($period);
        foreach (['top' => $ranking[0] ?? null, 'low' => $ranking[count($ranking) - 1] ?? null] as $kind => $row) {
            $classroom = $row !== null ? Classroom::query()->find($row['classroom_id']) : null;
            if ($classroom !== null && ! ClassCleanlinessAward::query()->where(['classroom_id' => $classroom->id, 'period' => $period, 'kind' => $kind])->exists()) {
                $service->award($counselor, $classroom, $period, $kind);
            }
        }
    }

    /**
     * Contoh pelanggaran lintas 3 tingkat keparahan pada beberapa siswa di 2 bulan (ADR-048, T-1904).
     *
     * @param  array<int, mixed>  $students
     */
    private function seedSeverityViolations(User $counselor, AcademicYear $year, array $students, CarbonImmutable $now): void
    {
        if ($students === []) {
            return;
        }

        $ringan = PointRule::query()->firstOrCreate(
            ['unit_id' => null, 'code' => 'P-03'],
            ['name' => 'Terlambat masuk sekolah', 'category' => PointCategory::Violation->value, 'severity' => PointSeverity::Ringan->value, 'points' => 3, 'is_active' => true],
        );
        $sedang = PointRule::query()->firstOrCreate(
            ['unit_id' => null, 'code' => 'P-01'],
            ['name' => 'Tidak membawa alat sholat', 'category' => PointCategory::Violation->value, 'severity' => PointSeverity::Sedang->value, 'points' => 5, 'is_active' => true],
        );
        $berat = PointRule::query()->firstOrCreate(
            ['unit_id' => null, 'code' => 'P-DEMO-BERAT'],
            ['name' => 'Membawa barang terlarang / berkelahi', 'category' => PointCategory::Violation->value, 'severity' => PointSeverity::Berat->value, 'points' => 20, 'is_active' => true],
        );

        $prevMonthDate = $now->subMonthNoOverflow()->startOfMonth()->addDays(9)->toDateString();
        $currMonthDate = $now->startOfMonth()->addDays(min(1, $now->day - 1))->toDateString();

        $entries = [
            [$students[0], $ringan, $prevMonthDate, 'Demo adab: terlambat bulan lalu'],
            [$students[0], $sedang, $currMonthDate, 'Demo adab: alat sholat bulan ini'],
            [$students[0], $berat, $currMonthDate, 'Demo adab: pelanggaran berat bulan ini'],
            [$students[1] ?? $students[0], $sedang, $prevMonthDate, 'Demo adab: atribut bulan lalu'],
            [$students[1] ?? $students[0], $ringan, $currMonthDate, 'Demo adab: terlambat bulan ini'],
            [$students[2] ?? $students[0], $ringan, $currMonthDate, 'Demo adab: kebersihan bulan ini'],
        ];

        $records = app(BehaviorRecordService::class);
        foreach ($entries as [$studentId, $rule, $occurredOn, $note]) {
            $exists = BehaviorRecord::query()
                ->where('student_id', (int) $studentId)
                ->where('point_rule_id', $rule->id)
                ->where('note', $note)
                ->exists();
            if ($exists) {
                continue;
            }
            $records->recordMany($counselor, [(int) $studentId], $rule, $occurredOn, $note, null, $year);
        }
    }
}
