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
     * Pengaturan cetak berlaku untuk semua rombel satu unit pada satu semester & jenis rapor.
     *
     * @param  array<string, string|bool|null>  $data
     */
    public function saveSettings(User $actor, int $unitId, int $academicYearId, ReportTerm $term, array $data): ReportPrintSetting
    {
        return DB::transaction(function () use ($actor, $unitId, $academicYearId, $term, $data): ReportPrintSetting {
            $setting = ReportPrintSetting::query()->updateOrCreate(
                ['unit_id' => $unitId, 'academic_year_id' => $academicYearId, 'term' => $term->value],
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

    /** PDF Sampul (`cover`) atau Identitas Peserta Didik (`identity`) untuk satu siswa atau seluruh rombel. */
    public function renderIdentity(Classroom $classroom, ReportTerm $term, string $mode, ?int $studentId = null): DomPdf
    {
        $data = [...$this->builder->identity($classroom, $term, $studentId), 'mode' => $mode];
        $paper = $this->builder->settings($classroom, $term)['paper'] === 'f4' ? self::F4 : 'a4';

        return $this->pdf->make('pdf.report-card-identity', $data, $paper, 'portrait', false);
    }

    /** Simpan PDF rapor tiap siswa ke `report_cards` dan terbitkan ke portal wali. */
    public function publish(User $actor, Classroom $classroom, ReportTerm $term): int
    {
        if (! ReportLock::query()->where('classroom_id', $classroom->id)->where('term', $term->value)->exists()) {
            throw ValidationException::withMessages(['publish' => 'Kunci rapor rombel lebih dulu sebelum diterbitkan.']);
        }

        $year = $classroom->academicYear()->firstOrFail();
        $key = self::semesterKey($term, $year->semester);
        $count = 0;

        // Data rapor satu kelas dibangun sekali; tiap PDF siswa memakai potongannya.
        $data = $this->builder->build($classroom, $term);
        $paper = $data['settings']['paper'] === 'f4' ? self::F4 : 'a4';
        foreach ($this->homeroom->students($classroom)->values() as $index => $student) {
            $pdf = $this->pdf->make('pdf.report-card-rdm', [...$data, 'students' => [$data['students'][$index]]], $paper, 'portrait', false);
            $this->reportCards->storeGenerated($actor, $student, $year, $key, $pdf->output());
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
