<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Unit;
use App\Services\Academic\TeachingLoadService;
use App\Support\ExcelCell;
use App\Support\SchoolContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Akademik > Beban Mengajar Guru (permintaan klien): mapel & kelas yang diajar tiap guru dan
 * jumlah JP per minggu, dasar honor mengajar di penggajian (JP/minggu × tarif per JP).
 */
class TeachingLoadController extends Controller
{
    public function __construct(private readonly TeachingLoadService $loads) {}

    public function index(Request $request): Response
    {
        [$unit, $year] = $this->scope($request);
        $all = $unit === null || $year === null ? [] : $this->loads->build($unit->id, $year->id);
        $teacherId = $request->integer('teacher_id') ?: null;

        return Inertia::render('admin/academic/teaching-loads', [
            'teachers' => array_map(fn (array $t): array => ['id' => $t['teacher_id'], 'name' => $t['teacher']], $all),
            'loads' => $teacherId === null ? $all : array_values(array_filter($all, fn (array $t): bool => $t['teacher_id'] === $teacherId)),
            'teacherId' => $teacherId,
            'unitName' => $unit?->name,
            'yearLabel' => $year?->label(),
            'totals' => ['teachers' => count($all), 'jp' => array_sum(array_column($all, 'jp'))],
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        [$unit, $year] = $this->scope($request);
        abort_if($unit === null || $year === null, 404);
        $teacherId = $request->integer('teacher_id') ?: null;
        $loads = $this->loads->build($unit->id, $year->id, $teacherId);

        $options = new Options;
        $options->setColumnWidth(5, 1);
        $options->setColumnWidth(32, 2);
        $options->setColumnWidth(30, 3);
        $options->setColumnWidth(12, 4);
        $path = tempnam(sys_get_temp_dir(), 'beban').'.xlsx';
        $writer = new Writer($options);
        $writer->openToFile($path);
        $bold = (new Style)->withFontBold(true);
        $text = static fn (?string $v): string => ExcelCell::neutralize((string) $v);

        $writer->getCurrentSheet()->setName('Rekap');
        $writer->addRow(Row::fromValuesWithStyle(['REKAP BEBAN MENGAJAR GURU · '.$text($unit->name)], $bold));
        $writer->addRow(Row::fromValues([$text($year->label())]));
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValuesWithStyle(['No', 'Guru', 'Jumlah Mapel', 'Jumlah Kelas', 'JP/Minggu'], $bold));
        foreach ($loads as $i => $t) {
            $writer->addRow(Row::fromValues([$i + 1, $text($t['teacher']), $t['subjects'], $t['classes'], $t['jp']]));
        }
        $writer->addRow(Row::fromValuesWithStyle(['', 'Total', '', '', array_sum(array_column($loads, 'jp'))], $bold));

        $writer->addNewSheetAndMakeItCurrent()->setName('Rincian');
        $writer->addRow(Row::fromValuesWithStyle(['No', 'Guru', 'Mata Pelajaran', 'Kelas', 'JP/Minggu', 'JP Terjadwal', 'Target JP'], $bold));
        $n = 0;
        foreach ($loads as $t) {
            foreach ($t['rows'] as $r) {
                $writer->addRow(Row::fromValues([++$n, $text($t['teacher']), $text($r['subject']), $text($r['classroom']), $r['jp'], $r['scheduled'], $r['target'] ?? '']));
            }
        }
        $writer->close();
        $name = preg_replace('/[^A-Za-z0-9.-]+/', '_', "Beban_Mengajar_{$unit->code}_{$year->name}");

        return response()->download($path, "{$name}.xlsx")->deleteFileAfterSend();
    }

    /**
     * @return array{0: Unit|null, 1: AcademicYear|null}
     */
    private function scope(Request $request): array
    {
        $context = SchoolContext::resolve($request->session());
        $unit = $context['unit'] !== null ? Unit::query()->where('code', $context['unit'])->first() : Unit::query()->orderBy('id')->first();
        $year = ($context['academicYearId'] !== null ? AcademicYear::query()->find($context['academicYearId']) : null)
            ?? AcademicYear::query()->where('is_active', true)->first();

        return [$unit, $year];
    }
}
