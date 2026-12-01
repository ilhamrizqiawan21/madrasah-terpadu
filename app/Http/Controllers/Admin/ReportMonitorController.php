<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Unit;
use App\Models\User;
use App\Services\Documents\Letterhead;
use App\Services\Documents\PdfRenderer;
use App\Services\ReportGrades\LedgerService;
use App\Services\ReportGrades\ReportContext;
use App\Services\ReportGrades\ReportMonitorService;
use App\Support\ExcelCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * E-Learning > Rapor untuk kepala madrasah (rapor-sts FR-KPL-*, hanya lihat): Pemantauan,
 * Rekap Nilai (leger), Kinerja Input Guru, dan unduh rekap. Rute hanya GET.
 */
class ReportMonitorController extends Controller
{
    public function __construct(
        private readonly ReportMonitorService $monitor,
        private readonly LedgerService $ledgers,
    ) {}

    public function dashboard(Request $request): Response
    {
        $context = ReportContext::from($request);
        $grade = $request->string('grade')->toString();
        $all = $this->monitor->classrooms($context->academicYearId, $context->unitId);

        return Inertia::render('admin/report-monitor/dashboard', [
            ...$this->monitor->dashboard($grade === '' ? $all : $all->where('grade', $grade)->values(), $context->term),
            'grades' => $all->pluck('grade')->unique()->values()->all(),
            'grade' => $grade,
            'term' => $context->term->value,
            'terms' => $context->terms(),
        ]);
    }

    public function ledger(Request $request): Response
    {
        $user = $this->user($request);
        $context = ReportContext::from($request);
        $classrooms = $context->classrooms($user);
        $classroom = $classrooms->firstWhere('id', $request->integer('classroom_id')) ?? $classrooms->first();
        $mode = in_array($request->string('mode')->toString(), LedgerService::MODES, true) ? $request->string('mode')->toString() : 'report';
        if ($classroom !== null) {
            Gate::authorize('viewReport', $classroom);
        }

        return Inertia::render('admin/report-monitor/ledger', [
            'classrooms' => array_values($classrooms->map(fn (Classroom $c): array => ['id' => $c->id, 'name' => $c->name, 'grade' => $c->grade])->all()),
            'classroom' => $classroom === null ? null : ['id' => $classroom->id, 'name' => $classroom->name, 'grade' => $classroom->grade],
            'ledger' => $classroom === null ? null : $this->ledgers->build($classroom, $context->term, $mode),
            'mode' => $mode,
            'term' => $context->term->value,
            'terms' => $context->terms(),
        ]);
    }

    public function teachers(Request $request): Response
    {
        $context = ReportContext::from($request);

        return Inertia::render('admin/report-monitor/teachers', [
            'rows' => $this->monitor->teachers($this->monitor->classrooms($context->academicYearId, $context->unitId), $context->term),
            'term' => $context->term->value,
            'terms' => $context->terms(),
        ]);
    }

    /** Unduh rekap progres seluruh kelas (FR-KPL-06): Excel atau PDF. */
    public function export(Request $request, PdfRenderer $pdf, Letterhead $letterhead): HttpResponse
    {
        $data = $request->validate(['format' => ['required', Rule::in(['pdf', 'excel'])]]);
        $context = ReportContext::from($request);
        $classrooms = $this->monitor->classrooms($context->academicYearId, $context->unitId, $request->string('grade')->toString());
        $dashboard = $this->monitor->dashboard($classrooms, $context->term);
        $code = collect($context->terms())->firstWhere('value', $context->term->value)['code'] ?? 'STS';
        $year = $context->academicYearId === null ? null : AcademicYear::query()->find($context->academicYearId);
        $name = preg_replace('/[^A-Za-z0-9.-]+/', '_', "Rekap_Nilai_{$code}_".($year->name ?? ''));

        if ($data['format'] === 'excel') {
            return response()->download($this->excel($dashboard, $code, $year?->label() ?? ''), "{$name}.xlsx")->deleteFileAfterSend();
        }

        $unit = $context->unitId !== null ? Unit::query()->find($context->unitId) : Unit::query()->orderBy('id')->first();

        return $pdf->download("{$name}.pdf", 'pdf.report-monitor', [
            'dashboard' => $dashboard,
            'code' => $code,
            'year' => $year?->label() ?? '',
            'kop' => $unit === null ? null : $letterhead->forUnit($unit),
        ], 'a4', 'portrait', true, true);
    }

    /**
     * @param  array<string, mixed>  $dashboard
     */
    private function excel(array $dashboard, string $code, string $year): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rekap').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName("Progres {$code}");
        $bold = (new Style)->withFontBold(true);
        $text = static fn (mixed $v): string => ExcelCell::neutralize((string) $v);

        $writer->addRow(Row::fromValuesWithStyle(["REKAP NILAI {$code} · ".$text($year)], $bold));
        $writer->addRow(Row::fromValues(["Nilai terkirim {$dashboard['stats']['submitted']} dari {$dashboard['stats']['total']} mapel-kelas ({$dashboard['stats']['percent']}%)"]));
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValuesWithStyle(['Kelas', 'Wali Kelas', 'Mapel terkirim', 'Status', 'Rerata', 'Siswa belum tercapai'], $bold));
        foreach ($dashboard['classes'] as $row) {
            $writer->addRow(Row::fromValues([
                $text($row['name']),
                $text($row['homeroom'] ?? '-'),
                "{$row['submitted']}/{$row['total']}",
                $row['locked'] ? 'Dikunci' : 'Belum dikunci',
                $row['average'] ?? '',
                $row['below_students'],
            ]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Belum kirim');
        $writer->addRow(Row::fromValuesWithStyle(['Guru', 'Mapel', 'Kelas', 'Belum diisi'], $bold));
        foreach ($dashboard['pending'] as $row) {
            $writer->addRow(Row::fromValues([$text($row['teacher']), $text($row['subject']), $text(implode(', ', $row['classes'])), $row['missing']]));
        }
        $writer->close();

        return $path;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
