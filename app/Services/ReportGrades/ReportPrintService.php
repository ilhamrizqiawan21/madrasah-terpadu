<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\ReportTerm;
use App\Enums\Semester;
use App\Models\Classroom;
use App\Models\ReportLock;
use App\Models\ReportPrintSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\PdfRenderer;
use App\Services\Elearning\ReportCardService;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan cetak, PDF rapor format RDM, dan terbit rapor STS ke portal wali (ADR-043, T-1805).
 * Rapor akhir semester hanya dicetak; rapor resmi SAS/SAT tetap dari RDM lewat unggah PDF.
 */
final class ReportPrintService
{
    /** F4 215 × 330 mm dalam poin. */
    private const array F4 = [0.0, 0.0, 609.45, 935.43];

    public function __construct(
        private readonly ReportCardBuilder $builder,
        private readonly PdfRenderer $pdf,
        private readonly ReportCardService $reportCards,
        private readonly HomeroomReportService $homeroom,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{title: string, place: string|null, printed_on: string|null, paper: string, show_parent_response: bool}  $data
     */
    public function saveSettings(User $actor, Classroom $classroom, ReportTerm $term, array $data): ReportPrintSetting
    {
        return DB::transaction(function () use ($actor, $classroom, $term, $data): ReportPrintSetting {
            $setting = ReportPrintSetting::query()->updateOrCreate(
                ['unit_id' => $classroom->unit_id, 'academic_year_id' => $classroom->academic_year_id, 'term' => $term->value],
                $data,
            );
            $this->audit->record('report_print_setting.saved', $setting, null, [...$data, 'term' => $term->value], $actor->id);

            return $setting;
        });
    }

    public function render(Classroom $classroom, ReportTerm $term, ?int $studentId = null): DomPdf
    {
        $data = $this->builder->build($classroom, $term, $studentId);
        $paper = $this->builder->settings($classroom, $term)['paper'] === 'f4' ? self::F4 : 'a4';

        return $this->pdf->make('pdf.report-card-rdm', $data, $paper, 'portrait', false);
    }

    /** Simpan PDF rapor STS tiap siswa ke `report_cards` dan terbitkan ke wali. */
    public function publish(User $actor, Classroom $classroom, ReportTerm $term): int
    {
        if ($term !== ReportTerm::Mid) {
            throw ValidationException::withMessages(['publish' => 'Rapor akhir semester diterbitkan dari RDM. Unggah PDF-nya di menu E-Rapor.']);
        }
        if (! ReportLock::query()->where('classroom_id', $classroom->id)->where('term', $term->value)->exists()) {
            throw ValidationException::withMessages(['publish' => 'Kunci rapor rombel lebih dulu sebelum diterbitkan.']);
        }

        $year = $classroom->academicYear()->firstOrFail();
        $key = self::semesterKey($term, $year->semester);
        $count = 0;

        foreach ($this->homeroom->students($classroom) as $student) {
            $this->reportCards->storeGenerated($actor, $student, $year, $key, $this->render($classroom, $term, $student->id)->output());
            $count++;
        }

        $this->audit->record('report.published', $classroom, null, ['term' => $term->value, 'students' => $count], $actor->id);

        return $count;
    }

    /** Kunci `report_cards.semester`: rapor STS memakai `sts-odd`/`sts-even` agar tidak menimpa PDF RDM. */
    public static function semesterKey(ReportTerm $term, Semester $semester): string
    {
        $base = $semester === Semester::Genap ? 'even' : 'odd';

        return $term === ReportTerm::Mid ? "sts-{$base}" : $base;
    }
}
