<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Domain\Grading\GradeCalculator;
use App\Enums\ReportTerm;
use App\Enums\SubjectCategory;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Services\Documents\Letterhead;
use App\Support\ExcelCell;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Leger nilai rapor per rombel (ADR-043, T-1806): kolom per mapel, jumlah, rerata,
 * peringkat (seri berbagi peringkat), dan rerata kelas per mapel. Nilai < KKTP ditandai.
 * Tampilan (rapor-sts FR-KPL-05): nilai rapor, rerata sumatif LM, atau nilai tes.
 *
 * @phpstan-type Ledger array{classroom: string, term_code: string, year: string, mode: string, mode_label: string, homeroom: string|null, submitted: int, subjects: list<array{code: string, name: string, kktp: int, average: string|null}>, rows: list<array{nisn: string|null, nis: string, name: string, scores: list<int|null>, below: list<bool>, total: int|null, average: string|null, rank: int|null}>}
 */
final class LedgerService
{
    public function __construct(
        private readonly GradeSheetBuilder $sheets,
        private readonly HomeroomReportService $homeroom,
        private readonly Letterhead $letterhead,
    ) {}

    public const array MODES = ['report', 'summative', 'test'];

    /** @return Ledger */
    public function build(Classroom $classroom, ReportTerm $term, string $mode = 'report'): array
    {
        $year = $classroom->academicYear()->firstOrFail();
        $assignments = $this->homeroom->assignments($classroom)
            ->sortBy(fn (TeachingAssignment $a): string => sprintf('%d %05d %s', $a->subject->category === SubjectCategory::Local ? 1 : 0, $a->subject->report_position, mb_strtoupper($a->subject->name)))
            ->values();

        $scores = [];
        $kktp = [];
        $submitted = 0;
        $sheets = $this->sheets->buildMany($assignments, $term);
        foreach ($assignments as $assignment) {
            $sheet = $sheets[$assignment->id];
            $kktp[$assignment->id] = $sheet['config']['kktp'];
            $submitted += $sheet['submitted_at'] !== null ? 1 : 0;
            foreach ($sheet['students'] as $row) {
                $scores[$assignment->id][$row['student_id']] = match ($mode) {
                    'summative' => GradeCalculator::round($row['average']),
                    'test' => GradeCalculator::round($term === ReportTerm::Mid ? $row['mid_test'] : $row['final_test']),
                    default => $row['report_score'],
                };
            }
        }

        $rows = [];
        foreach ($this->homeroom->students($classroom) as $student) {
            $values = [];
            $below = [];
            foreach ($assignments as $assignment) {
                $value = $scores[$assignment->id][$student->id] ?? null;
                $values[] = $value;
                $below[] = $value !== null && $value < $kktp[$assignment->id];
            }
            $filled = array_values(array_filter($values, fn (?int $v): bool => $v !== null));
            $rows[] = $this->row($student, $values, $below, $filled);
        }

        $subjects = [];
        foreach ($assignments->values() as $index => $assignment) {
            $column = array_values(array_filter(array_map(fn (array $r): ?int => $r['scores'][$index], $rows), fn (?int $v): bool => $v !== null));
            $subjects[] = [
                'code' => $assignment->subject->code,
                'name' => $assignment->subject->name,
                'kktp' => $kktp[$assignment->id],
                'average' => $column === [] ? null : self::decimal(array_sum($column) / count($column)),
            ];
        }

        $code = $term->code($year->semester);

        return [
            'classroom' => $classroom->name,
            'term_code' => $code,
            'year' => $year->label(),
            'mode' => $mode,
            'mode_label' => match ($mode) {
                'summative' => 'Rerata Sumatif LM',
                'test' => "Nilai Tes {$code}",
                default => "Nilai Rapor {$code}",
            },
            'homeroom' => $classroom->homeroomTeacher()->value('name'),
            'submitted' => $submitted,
            'subjects' => $subjects,
            'rows' => $this->rank($rows),
        ];
    }

    /**
     * @param  Ledger  $ledger
     * @return array{ledger: Ledger, kop: array<string, mixed>}
     */
    public function pdfData(Classroom $classroom, array $ledger): array
    {
        return ['ledger' => $ledger, 'kop' => $this->letterhead->forUnit($classroom->unit()->firstOrFail())];
    }

    /**
     * Excel leger; sel di bawah KKTP diberi latar merah muda. Mengembalikan path berkas sementara.
     *
     * @param  Ledger  $ledger
     */
    public function excel(array $ledger): string
    {
        $options = new Options;
        $options->setColumnWidth(5, 1);
        $options->setColumnWidth(14, 2);
        $options->setColumnWidth(32, 3);
        $path = tempnam(sys_get_temp_dir(), 'leger').'.xlsx';
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Leger '.$ledger['term_code']);

        $bold = (new Style)->withFontBold(true);
        $pink = (new Style)->withBackgroundColor('FFCDD2');
        $text = static fn (?string $v): string => ExcelCell::neutralize((string) $v);

        $writer->addRow(Row::fromValuesWithStyle(["LEGER NILAI {$ledger['term_code']} · KELAS ".$text($ledger['classroom'])], $bold));
        $writer->addRow(Row::fromValues([$text($ledger['year']).($ledger['mode'] !== 'report' ? ' · '.$ledger['mode_label'] : '')]));
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValuesWithStyle(['No', 'NISN', 'Nama', ...array_map(fn (array $s): string => $text($s['code']), $ledger['subjects']), 'Jumlah', 'Rerata', 'Peringkat'], $bold));

        foreach ($ledger['rows'] as $i => $row) {
            $cells = [
                Cell::fromValue($i + 1),
                Cell::fromValue($text($row['nisn'] ?? $row['nis'])),
                Cell::fromValue($text($row['name'])),
            ];
            foreach ($row['scores'] as $index => $score) {
                $cells[] = Cell::fromValue($score ?? '', $row['below'][$index] ? $pink : null);
            }
            foreach ([$row['total'] ?? '', $row['average'] ?? '', $row['rank'] ?? ''] as $value) {
                $cells[] = Cell::fromValue($value);
            }
            $writer->addRow(new Row($cells));
        }

        $writer->addRow(Row::fromValuesWithStyle(['', '', 'Rerata kelas', ...array_map(fn (array $s): string => $s['average'] ?? '', $ledger['subjects'])], $bold));
        $writer->addRow(Row::fromValues(['']));
        foreach ($ledger['subjects'] as $subject) {
            $writer->addRow(Row::fromValues(['', $text($subject['code']), $text($subject['name']), "KKTP {$subject['kktp']}"]));
        }
        $writer->close();

        return $path;
    }

    /**
     * @param  list<int|null>  $values
     * @param  list<bool>  $below
     * @param  list<int>  $filled
     * @return array{nisn: string|null, nis: string, name: string, scores: list<int|null>, below: list<bool>, total: int|null, average: string|null, rank: int|null}
     */
    private function row(Student $student, array $values, array $below, array $filled): array
    {
        return [
            'nisn' => $student->nisn,
            'nis' => $student->nis,
            'name' => $student->name,
            'scores' => $values,
            'below' => $below,
            'total' => $filled === [] ? null : array_sum($filled),
            'average' => $filled === [] ? null : self::decimal(array_sum($filled) / count($filled)),
            'rank' => null,
        ];
    }

    /**
     * Peringkat berdasarkan jumlah; nilai sama berbagi peringkat (1, 2, 2, 4).
     *
     * @param  list<array{nisn: string|null, nis: string, name: string, scores: list<int|null>, below: list<bool>, total: int|null, average: string|null, rank: int|null}>  $rows
     * @return list<array{nisn: string|null, nis: string, name: string, scores: list<int|null>, below: list<bool>, total: int|null, average: string|null, rank: int|null}>
     */
    private function rank(array $rows): array
    {
        $totals = array_values(array_filter(array_map(fn (array $r): ?int => $r['total'], $rows), fn (?int $t): bool => $t !== null));
        rsort($totals);

        foreach ($rows as $i => $row) {
            if ($row['total'] !== null) {
                $position = array_search($row['total'], $totals, true);
                $rows[$i]['rank'] = is_int($position) ? $position + 1 : null;
            }
        }

        return $rows;
    }

    /** Satu desimal dengan koma (81,4) seperti rerata di leger rapor-sts. */
    private static function decimal(float|int $value): string
    {
        return number_format(round($value, 1), 1, ',', '');
    }
}
