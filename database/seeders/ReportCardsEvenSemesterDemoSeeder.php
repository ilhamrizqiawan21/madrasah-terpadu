<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ReportTerm;
use App\Enums\Semester;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\PromotionDecision;
use App\Models\PromotionSubmission;
use App\Models\User;
use App\Services\ReportGrades\HomeroomReportService;
use App\Services\ReportGrades\ReportPrintService;
use App\Services\Students\PromotionDecisionService;
use RuntimeException;

/**
 * Data demo semester GENAP untuk rapor SAT dan keputusan kenaikan kelas (ADR-043).
 * Membuat semester genap (tidak aktif) dengan rombel MI yang sama dengan semester ganjil aktif,
 * mengisi rapor STS + SAT, lalu keputusan kenaikan/kelulusan wali kelas:
 * 1-A dikunci + rapor SAT terbit; 3-A, 4-A, 6-A lengkap; kelas lain sebagian.
 * Buka lewat pemilih semester "2026/2027 Genap". Jalankan setelah ReportCardsDemoSeeder.
 * Idempoten; menolak jalan di produksi.
 */
class ReportCardsEvenSemesterDemoSeeder extends ReportCardsDemoSeeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('ReportCardsEvenSemesterDemoSeeder dilarang berjalan di produksi.');
        }

        $odd = AcademicYear::query()->where('is_active', true)->firstOrFail();
        if ($odd->semester !== Semester::Ganjil) {
            throw new RuntimeException('Semester aktif harus ganjil; seeder ini membuat pasangan genapnya.');
        }
        $even = AcademicYear::query()->firstOrCreate(
            ['name' => $odd->name, 'semester' => Semester::Genap->value],
            ['starts_on' => $odd->ends_on->addDays(16)->toDateString(), 'ends_on' => $odd->ends_on->addMonths(6)->toDateString(), 'is_active' => false],
        );

        $this->copyClassrooms($odd, $even);
        $this->seedSemester($even, true);
        $this->promotionDecisions($even);

        // Terbitkan ulang rapor SAT 1-A agar PDF memuat keputusan kenaikan kelas.
        $first = Classroom::query()->where('academic_year_id', $even->id)->where('name', '1-A')->first();
        if ($first !== null) {
            app(ReportPrintService::class)->publish(User::query()->findOrFail($first->homeroom_teacher_id), $first, ReportTerm::Final);
        }
    }

    /** Rombel MI semester genap = rombel ganjil yang sama (nama, tingkat, wali) beserta siswa aktifnya. */
    private function copyClassrooms(AcademicYear $odd, AcademicYear $even): void
    {
        $homeroom = app(HomeroomReportService::class);
        $classrooms = Classroom::query()
            ->where('academic_year_id', $odd->id)
            ->where('is_active', true)
            ->whereNotNull('homeroom_teacher_id')
            ->whereHas('unit', fn ($q) => $q->where('code', 'MI'))
            ->get();

        foreach ($classrooms as $source) {
            $target = Classroom::query()->firstOrCreate(
                ['academic_year_id' => $even->id, 'unit_id' => $source->unit_id, 'name' => $source->name],
                ['grade' => $source->grade, 'major_id' => $source->major_id, 'capacity' => $source->capacity, 'homeroom_teacher_id' => $source->homeroom_teacher_id, 'is_active' => true],
            );
            foreach ($homeroom->students($source) as $student) {
                if ($student->status !== StudentStatus::Active) {
                    continue;
                }
                Enrollment::query()->firstOrCreate(
                    ['student_id' => $student->id, 'academic_year_id' => $even->id],
                    ['classroom_id' => $target->id],
                );
            }
        }
    }

    /** Wali kelas mengajukan keputusan; satu siswa per kelas tinggal kelas (dengan catatan) kecuali 1-A. */
    private function promotionDecisions(AcademicYear $even): void
    {
        $service = app(PromotionDecisionService::class);
        $admin = User::query()->where('username', 'admin.uji')->firstOrFail();
        $service->open($even, $admin);

        $classrooms = Classroom::query()->where('academic_year_id', $even->id)->whereNotNull('homeroom_teacher_id')->get();
        foreach ($classrooms as $classroom) {
            PromotionDecision::query()->where('classroom_id', $classroom->id)->delete();
            PromotionSubmission::query()->where('classroom_id', $classroom->id)->delete();
            if (! in_array($classroom->name, ['1-A', '3-A', '4-A', '6-A'], true)) {
                continue;
            }

            $final = $service->isFinalGrade($classroom);
            $entries = [];
            foreach (app(HomeroomReportService::class)->students($classroom)->values() as $i => $student) {
                $entries[$student->id] = $i === 4 && $classroom->name !== '1-A'
                    ? ['decision' => $final ? PromotionDecision::NOT_GRADUATE : PromotionDecision::RETAIN, 'note' => 'Belum mencapai KKTP di beberapa mapel inti; perlu pendampingan belajar.']
                    : ['decision' => $final ? PromotionDecision::GRADUATE : PromotionDecision::PROMOTE, 'note' => null];
            }
            $service->save($classroom, $entries, User::query()->findOrFail($classroom->homeroom_teacher_id), true);
            $this->command?->info("Keputusan kenaikan {$classroom->name}: ".count($entries).' siswa diajukan.');
        }
    }
}
