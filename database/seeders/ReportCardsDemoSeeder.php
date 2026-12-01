<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Gender;
use App\Enums\ReportTerm;
use App\Enums\StudentStatus;
use App\Enums\SubjectCategory;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\LearningObjective;
use App\Models\ReportHomeroomRecord;
use App\Models\ReportKktpDefault;
use App\Models\ReportLock;
use App\Models\ReportPrintSetting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\User;
use App\Services\ReportGrades\GradeSheetBuilder;
use App\Services\ReportGrades\HomeroomReportService;
use App\Services\ReportGrades\ReportPrintService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data demo E-Rapor alur rapor-sts (ADR-043) untuk unit MI semester aktif, supaya semua layar
 * terisi dan semua status terlihat:
 * - mapel MI lengkap (PAI dicetak sebagai sub-mapel A–D, mulok), KKTP bawaan, pengaturan cetak STS;
 * - tiap mapel-kelas: 3–4 LM (diambil dari TP bila ada; LM terakhir setelah tengah semester) + nilai;
 * - 1-A: semua terkirim, kehadiran & catatan, dikunci, rapor STS terbit ke wali;
 * - 3-A, 4-A: semua terkirim, belum dikunci; 1-B, 2-A, 5-A: sebagian belum kirim / nilai belum lengkap;
 * - 6-A: baru sebagian nilai diisi (untuk Pemantauan & Kinerja Input Guru).
 * Idempoten (menimpa data demo nilai MI semester aktif); menolak jalan di produksi.
 */
class ReportCardsDemoSeeder extends Seeder
{
    /** kode => [nama, grup rapor, urutan, kategori] */
    private const array SUBJECTS = [
        'QH' => ["Al-Qur'an Hadis", 'Pendidikan Agama Islam', 1, 'national'],
        'AQD' => ['Akidah Akhlak', 'Pendidikan Agama Islam', 2, 'national'],
        'FQH' => ['Fiqih', 'Pendidikan Agama Islam', 3, 'national'],
        'SKI' => ['Sejarah Kebudayaan Islam', 'Pendidikan Agama Islam', 4, 'national'],
        'PP' => ['Pendidikan Pancasila', null, 5, 'national'],
        'BIN' => ['Bahasa Indonesia', null, 6, 'national'],
        'MTK' => ['Matematika', null, 7, 'national'],
        'IPA' => ['Ilmu Pengetahuan Alam', null, 8, 'national'],
        'ARB' => ['Bahasa Arab', null, 9, 'national'],
        'PJOK' => ['Pendidikan Jasmani, Olahraga, dan Kesehatan', null, 10, 'national'],
        'SBDP' => ['Seni Budaya dan Prakarya', null, 11, 'national'],
        'BDR' => ['Bahasa Daerah', null, 20, 'local'],
    ];

    /** Ringkasan LM cadangan bila mapel belum punya Tujuan Pembelajaran. */
    private const array FALLBACK_SCOPES = [
        'memahami konsep dasar materi pokok bab pertama',
        'menerapkan konsep dalam penyelesaian soal sehari-hari',
        'menganalisis contoh dan bukan contoh pada materi bab kedua',
        'menyajikan hasil pengamatan secara lisan dan tulisan',
    ];

    private const array NOTES = [
        'Pertahankan semangat belajarmu. Tingkatkan lagi pembiasaan salat duha dan tadarus Al-Qur\'an.',
        'Prestasimu sangat baik. Terus jadi teladan bagi teman-temanmu.',
        'Perbaiki kehadiran dan fokus belajar di kelas. Ustaz/Ustazah yakin kamu bisa lebih baik.',
        'Sudah menunjukkan kemajuan. Rajinlah bertanya bila belum paham.',
        'Tingkatkan ketelitian dalam mengerjakan tugas dan jaga kebersihan kelas.',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('ReportCardsDemoSeeder dilarang berjalan di produksi.');
        }

        $this->seedSemester(AcademicYear::query()->where('is_active', true)->firstOrFail(), false);
    }

    /**
     * Isi rapor satu semester. `$withFinal` juga mengisi LM paruh kedua, tes SAS/SAT,
     * kiriman & kehadiran rapor akhir; kunci/terbit diterapkan ke rapor akhir.
     */
    protected function seedSemester(AcademicYear $year, bool $withFinal): void
    {
        mt_srand(2026 + $year->id);
        $admin = User::query()->where('username', 'admin.uji')->firstOrFail();
        $classrooms = Classroom::query()
            ->where('academic_year_id', $year->id)
            ->where('is_active', true)
            ->whereNotNull('homeroom_teacher_id')
            ->whereHas('unit', fn ($q) => $q->where('code', 'MI'))
            ->orderBy('grade')->orderBy('name')
            ->get();
        if ($classrooms->isEmpty()) {
            throw new RuntimeException('Belum ada kelas MI dengan wali kelas di semester aktif. Jalankan DemoSeeder/ModulesDemoSeeder dulu.');
        }
        $unitId = $classrooms->first()->unit_id;
        $teachers = User::role('guru')->orderBy('id')->pluck('id')->values();

        $subjects = $this->subjects($unitId);
        $this->kktpDefaults($subjects, array_values($classrooms->map(fn (Classroom $c): string => $c->grade)->unique()->all()));
        $this->printSettings($unitId, $year->id);
        $lockTerm = $withFinal ? ReportTerm::Final : ReportTerm::Mid;

        foreach ($classrooms as $index => $classroom) {
            $this->resetClassroom($classroom);
            $plan = match ($classroom->name) {
                '1-A' => ['fill' => 1.0, 'submit' => 1.0, 'lock' => true, 'publish' => true],
                '3-A', '4-A' => ['fill' => 1.0, 'submit' => 1.0, 'lock' => false, 'publish' => false],
                // Semester genap: kelas akhir lengkap agar alur kelulusan bisa dicoba.
                '6-A' => $withFinal
                    ? ['fill' => 1.0, 'submit' => 1.0, 'lock' => false, 'publish' => false]
                    : ['fill' => 0.4, 'submit' => 0.0, 'lock' => false, 'publish' => false],
                default => ['fill' => 0.85, 'submit' => 0.6, 'lock' => false, 'publish' => false],
            };
            $assignments = $this->assignments($classroom, $subjects, $teachers, $index);
            $this->ensureStudents($classroom, 15);
            $students = app(HomeroomReportService::class)->students($classroom);

            foreach ($assignments as $i => $assignment) {
                $complete = $i < (int) round($assignments->count() * $plan['fill']);
                $this->grade($assignment, array_values($students->map(fn (Student $s): int => $s->id)->all()), $complete, $withFinal);
                if ($complete && $i < (int) round($assignments->count() * $plan['submit'])) {
                    foreach ($withFinal ? [ReportTerm::Mid, ReportTerm::Final] : [ReportTerm::Mid] as $term) {
                        GradeSubmission::query()->create([
                            'teaching_assignment_id' => $assignment->id, 'term' => $term->value,
                            'submitted_by' => $assignment->user_id, 'submitted_at' => now()->subDays(mt_rand(1, 10)),
                        ]);
                    }
                }
            }

            foreach ($withFinal ? [ReportTerm::Mid, ReportTerm::Final] : [ReportTerm::Mid] as $term) {
                $this->homeroomRecords($classroom, $admin, $term);
            }

            if ($plan['lock']) {
                ReportLock::query()->create(['classroom_id' => $classroom->id, 'term' => $lockTerm->value, 'locked_by' => (int) $classroom->homeroom_teacher_id, 'locked_at' => now()]);
            }
            if ($plan['publish']) {
                $homeroom = User::query()->findOrFail($classroom->homeroom_teacher_id);
                app(ReportPrintService::class)->publish($homeroom, $classroom, $lockTerm);
            }
            $this->command?->info("Rapor demo {$classroom->name}: {$assignments->count()} mapel, {$students->count()} siswa.");
        }
    }

    private const array FIRST = ['Ahmad', 'Aisyah', 'Muhammad', 'Fatimah', 'Rizki', 'Nurul', 'Fauzan', 'Zahra', 'Dimas', 'Salsabila', 'Hafiz', 'Khadijah', 'Ilham', 'Nabila', 'Yusuf', 'Aulia', 'Rafi', 'Maryam'];

    private const array LAST = ['Pratama', 'Ramadhani', 'Hidayat', 'Nuraini', 'Saputra', 'Azzahra', 'Maulana', 'Rahmawati', 'Firdaus', 'Kamila'];

    /** Tambah siswa demo aktif bila kelas kurang dari $min siswa aktif (siswa terhapus/nonaktif tidak dipulihkan). */
    protected function ensureStudents(Classroom $classroom, int $min): void
    {
        $active = app(HomeroomReportService::class)->students($classroom)->count();
        for ($i = $active; $i < $min; $i++) {
            $gender = $i % 2 === 0 ? Gender::Male : Gender::Female;
            $name = self::FIRST[($i * 7 + (int) $classroom->id) % count(self::FIRST)].' '.self::LAST[($i * 3 + (int) $classroom->id) % count(self::LAST)];
            $student = Student::query()->create([
                'unit_id' => $classroom->unit_id,
                'nis' => sprintf('9%02d%04d', $classroom->id, $i + 1),
                'nisn' => sprintf('09%08d', $classroom->id * 1000 + $i + 1),
                'name' => mb_strtoupper($name),
                'gender' => $gender,
                'birth_place' => 'Kolaka',
                'status' => StudentStatus::Active,
            ]);
            Enrollment::query()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $classroom->academic_year_id]);
        }
    }

    /** @return array<string, Subject> */
    protected function subjects(int $unitId): array
    {
        $out = [];
        foreach (self::SUBJECTS as $code => [$name, $group, $position, $category]) {
            $subject = Subject::query()->firstOrNew(['unit_id' => $unitId, 'code' => $code]);
            $subject->fill([
                'name' => $subject->exists ? $subject->name : $name,
                'category' => SubjectCategory::from($category),
                'report_group' => $group,
                'report_position' => $position,
                'is_active' => true,
            ])->save();
            $out[$code] = $subject;
        }

        return $out;
    }

    /**
     * @param  array<string, Subject>  $subjects
     * @param  list<string>  $grades
     */
    protected function kktpDefaults(array $subjects, array $grades): void
    {
        foreach ($subjects as $code => $subject) {
            foreach ($grades as $grade) {
                ReportKktpDefault::query()->updateOrCreate(
                    ['subject_id' => $subject->id, 'grade' => $grade],
                    ['kktp' => in_array($code, ['MTK', 'ARB'], true) ? 65 : (in_array($code, ['QH', 'AQD', 'FQH', 'SKI'], true) ? 75 : 70)],
                );
            }
        }
    }

    protected function printSettings(int $unitId, int $yearId): void
    {
        $year = AcademicYear::query()->findOrFail($yearId);
        $midDate = $year->is_active ? now()->toDateString() : $year->starts_on->addMonths(3)->toDateString();
        $finalDate = $year->ends_on->subDays(5)->toDateString();
        ReportPrintSetting::query()->updateOrCreate(
            ['unit_id' => $unitId, 'academic_year_id' => $yearId, 'term' => ReportTerm::Final->value],
            [
                'title' => 'LAPORAN HASIL BELAJAR', 'score_label' => 'Nilai', 'place' => 'Kolaka',
                'printed_on' => $finalDate, 'paper' => 'a4',
                'show_competency' => true, 'show_attendance' => true, 'show_homeroom_note' => true, 'show_parent_response' => true,
                'show_extracurricular' => true, 'show_achievement' => true, 'show_total_row' => false,
            ],
        );
        ReportPrintSetting::query()->updateOrCreate(
            ['unit_id' => $unitId, 'academic_year_id' => $yearId, 'term' => ReportTerm::Mid->value],
            [
                'title' => 'LAPORAN HASIL SUMATIF TENGAH SEMESTER', 'score_label' => 'Nilai STS', 'place' => 'Kolaka',
                'printed_on' => $midDate, 'paper' => 'a4',
                'show_competency' => true, 'show_attendance' => true, 'show_homeroom_note' => true, 'show_parent_response' => true,
                'show_extracurricular' => true, 'show_achievement' => true, 'show_total_row' => false,
            ],
        );
    }

    /** Hapus nilai/kiriman/kunci/kehadiran demo kelas ini agar seeder bisa diulang. */
    protected function resetClassroom(Classroom $classroom): void
    {
        DB::transaction(function () use ($classroom): void {
            $ids = TeachingAssignment::query()->where('classroom_id', $classroom->id)->where('academic_year_id', $classroom->academic_year_id)->pluck('id');
            GradeSubmission::query()->whereIn('teaching_assignment_id', $ids)->delete();
            TestScore::query()->whereIn('teaching_assignment_id', $ids)->delete();
            DB::table('competency_overrides')->whereIn('teaching_assignment_id', $ids)->delete();
            DB::table('grading_configs')->whereIn('teaching_assignment_id', $ids)->delete();
            AssessmentScope::query()->whereIn('teaching_assignment_id', $ids)->delete();
            ReportLock::query()->where('classroom_id', $classroom->id)->delete();
            ReportHomeroomRecord::query()->where('classroom_id', $classroom->id)->delete();
        });
    }

    /**
     * Penugasan semua mapel MI di kelas ini; penugasan lama dipertahankan gurunya.
     *
     * @param  array<string, Subject>  $subjects
     * @param  Collection<int, int>  $teachers
     * @return Collection<int, TeachingAssignment>
     */
    protected function assignments(Classroom $classroom, array $subjects, $teachers, int $offset)
    {
        $list = collect();
        $i = 0;
        foreach ($subjects as $subject) {
            $list->push(TeachingAssignment::query()->firstOrCreate(
                ['subject_id' => $subject->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $classroom->academic_year_id],
                ['user_id' => $teachers[($i + $offset) % $teachers->count()]],
            ));
            $i++;
        }

        return $list;
    }

    /**
     * @param  list<int>  $studentIds
     */
    protected function grade(TeachingAssignment $assignment, array $studentIds, bool $complete, bool $withFinal): void
    {
        $kktp = app(GradeSheetBuilder::class)->defaultKktp($assignment);
        $grade = $assignment->classroom()->value('grade');
        $objectives = LearningObjective::query()->where('subject_id', $assignment->subject_id)->where('grade', $grade)->orderBy('code')->limit(4)->get();
        $count = mt_rand(3, 4);
        $now = now();

        // Kemampuan dasar tiap siswa agar nilainya konsisten antar-mapel.
        $ability = [];
        foreach ($studentIds as $id) {
            $ability[$id] = 69 + ($id * 37 % 27);
        }

        for ($seq = 1; $seq <= $count; $seq++) {
            $objective = $objectives[$seq - 1] ?? null;
            $scope = AssessmentScope::query()->create([
                'teaching_assignment_id' => $assignment->id,
                'sequence' => $seq,
                'learning_objective_id' => $objective?->id,
                'summary' => mb_substr($objective->description ?? self::FALLBACK_SCOPES[$seq - 1], 0, 500),
                'kktp' => $kktp,
                // LM terakhir untuk paruh kedua semester (hanya dihitung di rapor SAS).
                'include_in_mid' => $seq < $count,
            ]);

            $rows = [];
            foreach ($studentIds as $n => $id) {
                $missing = ! $complete && $n % 3 === 0;
                $rows[] = [
                    'assessment_scope_id' => $scope->id, 'student_id' => $id,
                    'score' => $missing || ($seq === $count && ! $withFinal) ? null : min(100, $ability[$id] + mt_rand(-8, 12)),
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
            SummativeScore::query()->insert($rows);
        }

        $tests = [];
        foreach ($withFinal ? [ReportTerm::Mid, ReportTerm::Final] : [ReportTerm::Mid] as $term) {
            foreach ($studentIds as $n => $id) {
                if (! $complete && $n % 2 === 0) {
                    continue;
                }
                $tests[] = [
                    'teaching_assignment_id' => $assignment->id, 'student_id' => $id, 'term' => $term->value,
                    'score' => min(100, $ability[$id] + mt_rand(-10, 10)), 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        if ($tests !== []) {
            TestScore::query()->insert($tests);
        }
    }

    protected function homeroomRecords(Classroom $classroom, User $admin, ReportTerm $term): void
    {
        $service = app(HomeroomReportService::class);
        $rows = $service->rows($classroom, $term);
        $entries = [];
        foreach ($rows as $i => $row) {
            $entries[] = [
                'student_id' => $row['student_id'],
                'sick' => $row['sick'] + ($i % 4 === 0 ? 1 : 0),
                'permit' => $row['permit'] + ($i % 5 === 0 ? 1 : 0),
                'absent' => $row['absent'] + ($i % 9 === 0 ? 1 : 0),
                // Sebagian catatan dibiarkan kosong agar "Isi catatan massal" bisa dicoba.
                'note' => $i % 4 === 3 ? null : self::NOTES[$i % count(self::NOTES)],
            ];
        }
        if ($entries !== []) {
            $service->saveRecords(User::query()->findOrFail($classroom->homeroom_teacher_id ?? $admin->id), $classroom, $term, $entries);
        }
    }
}
