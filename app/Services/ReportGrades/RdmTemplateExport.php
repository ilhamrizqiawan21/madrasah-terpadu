<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\ReportTerm;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Support\ExcelCell;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Ekspor nilai dalam tata letak template nilai RDM (ADR-043, T-1803): sekolah menyalin
 * kolom Nilai dari berkas ini ke template yang diunduh dari RDM. Kolom ID Siswa kosong
 * karena berisi token RDM yang tidak bisa dibuat aplikasi.
 */
final class RdmTemplateExport
{
    public function __construct(private readonly GradeSheetBuilder $sheets) {}

    /** Satu sheet `SUM n` per lingkup materi (memakai nilai efektif pasca-remedial, ADR-051). Mengembalikan path berkas sementara. */
    public function summative(TeachingAssignment $assignment): string
    {
        $layout = $this->layout();
        $students = $this->sheets->students($assignment);
        $sheetData = $this->sheets->build($assignment, ReportTerm::Final);

        $sheets = array_map(static function (array $scope) use ($sheetData, $layout): array {
            $byStudent = collect($sheetData['students'])
                ->mapWithKeys(static fn (array $s): array => [$s['student_id'] => $s['scores'][$scope['id']] ?? null])
                ->filter(static fn (?string $v): bool => $v !== null);

            return [
                'name' => str_replace(':n', (string) $scope['sequence'], $layout['summative_sheet']),
                'title' => $layout['summative_title'],
                'label' => "Sumatif {$scope['sequence']}",
                'topic' => $scope['summary'],
                'scores' => $byStudent,
            ];
        }, $sheetData['scopes']);

        if ($sheets === []) {
            $sheets[] = ['name' => str_replace(':n', '1', $layout['summative_sheet']), 'title' => $layout['summative_title'], 'label' => 'Sumatif 1', 'topic' => '', 'scores' => collect()];
        }

        return $this->write($assignment, $students, $sheets);
    }

    /** Satu sheet tes (`STS 1`, `SAS 1`, atau `SAT 1`) memakai nilai efektif pasca-remedial (ADR-051). */
    public function test(TeachingAssignment $assignment, ReportTerm $term): string
    {
        $layout = $this->layout();
        $code = $this->code($assignment, $term);
        $sheetData = $this->sheets->build($assignment, $term);
        $field = $term === ReportTerm::Mid ? 'mid_test' : 'final_test';

        $scores = collect($sheetData['students'])
            ->mapWithKeys(static fn (array $s): array => [$s['student_id'] => $s[$field]])
            ->filter(static fn (?string $v): bool => $v !== null);

        return $this->write($assignment, $this->sheets->students($assignment), [[
            'name' => str_replace(':code', $code, $layout['test_sheet']),
            'title' => str_replace(':code', $code, $layout['test_title']),
            'label' => str_replace(':code', $code, $layout['test_sheet']),
            'topic' => "{$code} ".$assignment->subject()->value('name'),
            'scores' => $scores,
        ]]);
    }

    public function code(TeachingAssignment $assignment, ReportTerm $term): string
    {
        return $term->code($assignment->academicYear()->firstOrFail()->semester);
    }

    /**
     * @param  Collection<int, Student>  $students
     * @param  list<array{name: string, title: string, label: string, topic: string, scores: Collection<int, string>}>  $sheets
     */
    private function write(TeachingAssignment $assignment, Collection $students, array $sheets): string
    {
        $layout = $this->layout();
        $rows = $layout['rows'];
        $classSubject = $assignment->classroom()->value('name').'/'.$assignment->subject()->value('name');

        $options = new Options;
        foreach (array_keys($sheets) as $index) {
            // A1:F1 judul, B2:C2 nama penilaian, E2:F2 kelas/mapel, A3:A4 "Materi", B3:F4 isi materi.
            $options->mergeCells(0, $rows['title'], 5, $rows['title'], $index);
            $options->mergeCells(1, $rows['name'], 2, $rows['name'], $index);
            $options->mergeCells(4, $rows['name'], 5, $rows['name'], $index);
            $options->mergeCells(0, $rows['topic'], 0, $rows['topic'] + 1, $index);
            $options->mergeCells(1, $rows['topic'], 5, $rows['topic'] + 1, $index);
        }

        $path = tempnam(sys_get_temp_dir(), 'rdm').'.xlsx';
        $writer = new Writer($options);
        $writer->openToFile($path);
        $bold = (new Style)->withFontBold(true);
        $text = static fn (?string $value): string => ExcelCell::neutralize((string) $value);

        foreach ($sheets as $index => $sheet) {
            $current = $index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $current->setName($sheet['name']);
            foreach ($layout['widths'] as $column => $width) {
                $current->setColumnWidth($width, $column + 1);
            }
            foreach ($layout['hidden_columns'] as $column) {
                $current->setColumnHidden(true, $column);
            }

            $line = 1;
            $pad = function (int $until) use ($writer, &$line): void {
                for (; $line < $until; $line++) {
                    $writer->addRow(Row::fromValues(['']));
                }
            };

            $pad($rows['title']);
            $writer->addRow(Row::fromValuesWithStyle([$sheet['title']], $bold));
            $line++;
            $pad($rows['name']);
            $writer->addRow(Row::fromValues(['Nama', $text($sheet['label']), '', 'Kelas/Mapel:', $text($classSubject)]));
            $line++;
            $pad($rows['topic']);
            $writer->addRow(Row::fromValues(['Materi', $text($sheet['topic'])]));
            $line++;
            $pad($rows['header']);
            $writer->addRow(Row::fromValuesWithStyle($layout['header'], $bold));
            $line++;
            $pad($rows['data']);

            foreach ($students->values() as $i => $student) {
                $score = $sheet['scores']->get($student->id);
                $writer->addRow(Row::fromValues([
                    $i + 1,
                    '',
                    $text($student->nis),
                    $text($student->nisn),
                    $text($student->name),
                    $score === null ? '' : $this->number((string) $score),
                ]));
            }
        }

        $writer->close();

        return $path;
    }

    /** "85.00" → 85, "79.98" → 79.98 agar sel tersalin sebagai angka. */
    private function number(string $score): int|float
    {
        $value = (float) $score;

        return floor($value) === $value ? (int) $value : $value;
    }

    /**
     * @return array{summative_title: string, summative_sheet: string, test_title: string, test_sheet: string, rows: array{title: int<1, max>, name: int<1, max>, topic: int<1, max>, header: int<1, max>, data: int<1, max>}, header: list<string>, widths: list<float>, hidden_columns: list<int<1, max>>}
     */
    private function layout(): array
    {
        // Kunci versi memuat titik ("3.1"), jadi tidak bisa dibaca lewat notasi titik config().
        $versions = config()->array('rdm.versions');
        $config = is_array($versions[config()->string('rdm.version')] ?? null) ? $versions[config()->string('rdm.version')] : [];
        $text = static fn (string $key): string => is_string($config[$key] ?? null) ? $config[$key] : '';
        $list = static fn (string $key): array => is_array($config[$key] ?? null) ? array_values($config[$key]) : [];
        $rows = is_array($config['rows'] ?? null) ? $config['rows'] : [];

        return [
            'summative_title' => $text('summative_title'),
            'summative_sheet' => $text('summative_sheet'),
            'test_title' => $text('test_title'),
            'test_sheet' => $text('test_sheet'),
            'rows' => [
                'title' => max(1, (int) ($rows['title'] ?? 1)),
                'name' => max(1, (int) ($rows['name'] ?? 2)),
                'topic' => max(1, (int) ($rows['topic'] ?? 3)),
                'header' => max(1, (int) ($rows['header'] ?? 6)),
                'data' => max(1, (int) ($rows['data'] ?? 7)),
            ],
            'header' => array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $list('header')),
            'widths' => array_map(static fn (mixed $v): float => is_numeric($v) ? (float) $v : 10.0, $list('widths')),
            'hidden_columns' => array_map(static fn (mixed $v): int => max(1, is_numeric($v) ? (int) $v : 1), $list('hidden_columns')),
        ];
    }
}
