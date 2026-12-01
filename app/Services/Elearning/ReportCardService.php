<?php

declare(strict_types=1);

namespace App\Services\Elearning;

use App\Models\AcademicYear;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Penyimpanan PDF rapor yang dibuat aplikasi (ADR-043) ke `report_cards` untuk portal wali.
 */
final class ReportCardService
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Simpan PDF yang dibuat aplikasi (rapor STS format RDM, ADR-043) seperti PDF unggahan.
     */
    public function storeGenerated(
        User $actor,
        Student $student,
        AcademicYear $academicYear,
        string $semester,
        string $pdf,
        bool $publishNow = true,
    ): ReportCard {
        $storedPath = "report-cards/{$academicYear->id}/{$semester}/{$student->id}-".Str::uuid().'.pdf';

        if (! Storage::disk('local')->put($storedPath, $pdf)) {
            throw new \RuntimeException('Gagal menyimpan berkas PDF rapor.');
        }

        return $this->persist($actor, $student, $academicYear, $semester, $storedPath, $publishNow);
    }

    private function persist(
        User $actor,
        Student $student,
        AcademicYear $academicYear,
        string $semester,
        string $storedPath,
        bool $publishNow,
    ): ReportCard {
        try {
            return DB::transaction(function () use ($actor, $student, $academicYear, $semester, $storedPath, $publishNow): ReportCard {
                $existing = ReportCard::query()
                    ->where('student_id', $student->id)
                    ->where('academic_year_id', $academicYear->id)
                    ->where('semester', $semester)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $oldPath = $existing->file_path;
                    $existing->forceFill([
                        'file_path' => $storedPath,
                        'uploaded_by' => $actor->id,
                        'published_at' => $publishNow ? ($existing->published_at ?? now()) : $existing->published_at,
                    ])->save();

                    $this->audit->record('report_card.updated', $existing, null, [
                        'student_id' => $student->id,
                        'academic_year_id' => $academicYear->id,
                        'semester' => $semester,
                        'published' => $existing->published_at !== null,
                    ], $actor->id);

                    DB::afterCommit(static function () use ($oldPath): void {
                        Storage::disk('local')->delete($oldPath);
                    });

                    return $existing;
                }

                $created = ReportCard::query()->create([
                    'student_id' => $student->id,
                    'academic_year_id' => $academicYear->id,
                    'semester' => $semester,
                    'file_path' => $storedPath,
                    'published_at' => $publishNow ? now() : null,
                    'uploaded_by' => $actor->id,
                ]);

                $this->audit->record('report_card.uploaded', $created, null, [
                    'student_id' => $student->id,
                    'academic_year_id' => $academicYear->id,
                    'semester' => $semester,
                    'published' => $created->published_at !== null,
                ], $actor->id);

                return $created;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPath);

            throw $e;
        }
    }
}
