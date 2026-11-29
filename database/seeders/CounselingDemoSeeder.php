<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\CounselingSession;
use App\Models\DisciplineFollowup;
use App\Models\Enrollment;
use App\Models\GuardianSummons;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data demo Catatan Konseling & Surat Panggilan untuk akun BK (env DEMO_COUNSELOR, bawaan demo.bk).
 * Idempoten; menolak jalan di produksi.
 */
class CounselingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('CounselingDemoSeeder dilarang berjalan di produksi.');
        }

        $counselor = User::query()->where('username', (string) env('DEMO_COUNSELOR', 'demo.bk'))->firstOrFail();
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

        $followup = DisciplineFollowup::query()->where('status', 'open')->orderBy('id')->first();
        $targets = array_filter([
            [$followup?->student_id ?? $students[0], $followup?->id, 'Pembinaan kedisiplinan siswa'],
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
    }
}
