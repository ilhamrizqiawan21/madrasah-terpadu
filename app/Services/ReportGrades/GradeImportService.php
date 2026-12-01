<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\ReportTerm;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\ExcelCell;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Template & unggah Excel nilai dan kehadiran (rapor-sts 08-IMPORT-EXPORT §2, T-1808).
 * Tata letak: baris 1–2 keterangan, baris 3 header, data mulai baris 4; kolom ID = id siswa.
 * - Sumatif: satu sheet per SUM (`SUM1`, `SUM2`, ...; B1 ringkasan, B2 KKTP) + satu sheet kosong
 *   untuk SUM baru. Sheet baru berisi ringkasan → SUM baru dibuat.
 * - Tes: satu sheet (`STS`/`SAS`/`SAT`). Kehadiran: satu sheet `Kehadiran`.
 * Baris gagal dilaporkan (sheet, baris, alasan); bila > 20% baris gagal, seluruh file dibatalkan.
 * Penyimpanan lewat GradeEntryService/HomeroomReportService agar aturan kirim/kunci & audit tetap berlaku.
 *
 * @phpstan-type ImportResult array{saved: int, created: int, errors: list<string>}
 */
final class GradeImportService
{
    private const int FIRST_DATA_ROW = 4;

    private const float MAX_FAILED_RATIO = 0.2;

    public function __construct(
        private readonly GradeSheetBuilder $sheets,
        private readonly GradeEntryService $entries,
        private readonly HomeroomReportService $homeroom,
    ) {}

    public function summativeTemplate(TeachingAssignment $assignment): string
    {
        $assignment->loadMissing(['subject:id,name', 'classroom:id,name']);
        $sheet = $this->sheets->build($assignment, ReportTerm::Final);
        $students = $sheet['students'];

        return $this->write(function (Writer $writer, Style $bold) use ($assignment, $sheet, $students): void {
            $scopes = [...$sheet['scopes'], ['id' => null, 'sequence' => count($sheet['scopes']) + 1, 'summary' => '', 'kktp' => $sheet['config']['kktp'], 'include_in_mid' => true]];
            foreach ($scopes as $index => $scope) {
                if ($index > 0) {
                    $writer->addNewSheetAndMakeItCurrent();
                }
                $writer->getCurrentSheet()->setName('SUM'.$scope['sequence']);
                $writer->addRow(Row::fromValues(['Ringkasan TP/Lingkup Materi', ExcelCell::neutralize($scope['summary'])]));
                $writer->addRow(Row::fromValues(['KKTP', $scope['kktp'], $scope['id'] === null ? 'Sheet ini untuk SUM baru: isi ringkasan & nilai, atau biarkan kosong.' : "{$assignment->subject->name} · {$assignment->classroom->name}"]));
                $writer->addRow(Row::fromValuesWithStyle(['ID', 'NISN', 'Nama', 'L/P', 'Nilai'], $bold));
                foreach ($students as $s) {
                    $value = $scope['id'] === null ? null : ($s['scores'][$scope['id']] ?? null);
                    $writer->addRow(Row::fromValues([$s['student_id'], ExcelCell::neutralize((string) ($s['nisn'] ?? $s['nis'])), ExcelCell::neutralize($s['name']), (string) $s['gender'], $value === null ? '' : (float) $value]));
                }
            }
        });
    }

    /** @return ImportResult */
    public function importSummative(User $actor, TeachingAssignment $assignment, string $path, ReportTerm $term): array
    {
        $roster = $this->rosterIds($assignment);
        $scopes = AssessmentScope::query()->where('teaching_assignment_id', $assignment->id)->get();
        $errors = [];
        $rows = 0;
        $plans = [];

        foreach ($this->read($path) as $name => $sheetRows) {
            if (preg_match('/^SUM\s*(\d+)$/i', trim($name), $m) !== 1) {
                continue;
            }
            $sequence = (int) $m[1];
            $summary = trim((string) ($sheetRows[1][1] ?? ''));
            $kktpCell = $sheetRows[2][1] ?? null;
            $scores = [];
            foreach ($this->dataRows($sheetRows) as $line => $cells) {
                $rows++;
                $result = $this->scoreRow($cells, 4, $roster);
                if (is_string($result)) {
                    $errors[] = "{$name} baris {$line}: {$result}";

                    continue;
                }
                $scores[$result[0]] = $result[1];
            }

            $scope = $scopes->first(fn (AssessmentScope $sc): bool => $sc->sequence === $sequence);
            if ($scope === null && ($summary === '' || array_filter($scores, fn ($v) => $v !== null) === [])) {
                continue;
            }
            $kktp = is_numeric($kktpCell) ? (int) $kktpCell : ($scope === null ? $this->sheets->config($assignment)['kktp'] : $scope->kktp);
            $plans[] = [$scope, [
                'summary' => $summary !== '' ? mb_substr($summary, 0, 500) : $scope->summary,
                'kktp' => max(1, min(100, $kktp)),
                'include_in_mid' => $scope === null ? $term === ReportTerm::Mid : $scope->include_in_mid,
                'learning_objective_id' => $scope?->learning_objective_id,
            ], $scores];
        }

        $this->guardFailures($errors, $rows);
        if ($plans === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ada sheet SUM berisi nilai. Gunakan template dari tombol Template Excel.']);
        }

        $saved = 0;
        $created = 0;
        DB::transaction(function () use ($actor, $assignment, $plans, &$saved, &$created): void {
            foreach ($plans as [$scope, $data, $scores]) {
                $this->entries->saveScopeWithScores($actor, $assignment, $scope, $data, $scores);
                $saved += count($scores);
                $created += $scope === null ? 1 : 0;
            }
        });

        return ['saved' => $saved, 'created' => $created, 'errors' => $errors];
    }

    public function testTemplate(TeachingAssignment $assignment, ReportTerm $term): string
    {
        $sheet = $this->sheets->build($assignment, $term);
        $code = $sheet['test_code'];
        $key = $term === ReportTerm::Mid ? 'mid_test' : 'final_test';

        return $this->write(function (Writer $writer, Style $bold) use ($sheet, $code, $key): void {
            $writer->getCurrentSheet()->setName($code);
            $writer->addRow(Row::fromValues(["Nilai tes {$code}", 'Kosong = belum dinilai (bukan 0).']));
            $writer->addRow(Row::fromValues(['KKTP', $sheet['config']['kktp']]));
            $writer->addRow(Row::fromValuesWithStyle(['ID', 'NISN', 'Nama', 'L/P', "Nilai {$code}"], $bold));
            foreach ($sheet['students'] as $s) {
                $writer->addRow(Row::fromValues([$s['student_id'], ExcelCell::neutralize((string) ($s['nisn'] ?? $s['nis'])), ExcelCell::neutralize($s['name']), (string) $s['gender'], $s[$key] === null ? '' : (float) $s[$key]]));
            }
        });
    }

    /** @return ImportResult */
    public function importTests(User $actor, TeachingAssignment $assignment, ReportTerm $term, string $path): array
    {
        $roster = $this->rosterIds($assignment);
        $sheets = $this->read($path);
        $sheetRows = reset($sheets) ?: [];
        $errors = [];
        $rows = 0;
        $entries = [];
        foreach ($this->dataRows($sheetRows) as $line => $cells) {
            $rows++;
            $result = $this->scoreRow($cells, 4, $roster);
            if (is_string($result)) {
                $errors[] = "Baris {$line}: {$result}";

                continue;
            }
            $entries[] = ['student_id' => $result[0], 'scores' => [], 'test' => $result[1]];
        }
        $this->guardFailures($errors, $rows);

        return ['saved' => $this->entries->saveScores($actor, $assignment, $term, $entries), 'created' => 0, 'errors' => $errors];
    }

    public function recordsTemplate(Classroom $classroom, ReportTerm $term): string
    {
        $rows = $this->homeroom->rows($classroom, $term);

        return $this->write(function (Writer $writer, Style $bold) use ($classroom, $rows): void {
            $writer->getCurrentSheet()->setName('Kehadiran');
            $writer->addRow(Row::fromValues(['Kehadiran & catatan wali kelas', ExcelCell::neutralize($classroom->name)]));
            $writer->addRow(Row::fromValues(['Sakit/Izin/Alpa dalam hari; catatan maksimal 500 karakter.']));
            $writer->addRow(Row::fromValuesWithStyle(['ID', 'NISN', 'Nama', 'Sakit', 'Izin', 'Alpa', 'Catatan Wali Kelas'], $bold));
            foreach ($rows as $r) {
                $writer->addRow(Row::fromValues([$r['student_id'], ExcelCell::neutralize((string) ($r['nisn'] ?? $r['nis'])), ExcelCell::neutralize($r['name']), $r['sick'], $r['permit'], $r['absent'], ExcelCell::neutralize($r['note'])]));
            }
        });
    }

    /** @return ImportResult */
    public function importRecords(User $actor, Classroom $classroom, ReportTerm $term, string $path): array
    {
        $roster = array_flip(array_values($this->homeroom->students($classroom)->map(fn (Student $s): int => $s->id)->all()));
        $sheets = $this->read($path);
        $sheetRows = reset($sheets) ?: [];
        $errors = [];
        $rows = 0;
        $entries = [];
        foreach ($this->dataRows($sheetRows) as $line => $cells) {
            $rows++;
            $id = $this->studentId($cells[0] ?? null, $roster);
            if ($id === null) {
                $errors[] = "Baris {$line}: ID siswa tidak dikenal di kelas ini.";

                continue;
            }
            $counts = [];
            foreach ([3 => 'sick', 4 => 'permit', 5 => 'absent'] as $col => $key) {
                $v = $cells[$col] ?? '';
                if ($v === '') {
                    $counts[$key] = 0;
                } elseif (is_numeric($v) && (float) $v >= 0 && (float) $v <= 366 && floor((float) $v) === (float) $v) {
                    $counts[$key] = (int) $v;
                } else {
                    $errors[] = "Baris {$line}: jumlah ketidakhadiran harus bilangan bulat 0–366.";

                    continue 2;
                }
            }
            $note = trim((string) ($cells[6] ?? ''));
            if (mb_strlen($note) > 500) {
                $errors[] = "Baris {$line}: catatan lebih dari 500 karakter.";

                continue;
            }
            $entries[] = ['student_id' => $id, 'sick' => $counts['sick'], 'permit' => $counts['permit'], 'absent' => $counts['absent'], 'note' => $note === '' ? null : $note];
        }
        $this->guardFailures($errors, $rows);
        if ($entries === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ada baris siswa yang bisa disimpan.']);
        }

        return ['saved' => $this->homeroom->saveRecords($actor, $classroom, $term, $entries), 'created' => 0, 'errors' => $errors];
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array<int, int>  $roster
     * @return array{0: int, 1: string|null}|string pesan galat bila baris tidak valid
     */
    private function scoreRow(array $cells, int $scoreColumn, array $roster): array|string
    {
        $id = $this->studentId($cells[0] ?? null, $roster);
        if ($id === null) {
            return 'ID siswa tidak dikenal di kelas ini.';
        }
        $value = $cells[$scoreColumn] ?? '';
        if ($value === '') {
            return [$id, null];
        }
        $value = is_string($value) ? str_replace(',', '.', trim($value)) : $value;
        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 100) {
            return 'nilai harus angka 0–100.';
        }

        return [$id, number_format((float) $value, 2, '.', '')];
    }

    /**
     * @param  array<int, int>  $roster
     */
    private function studentId(mixed $cell, array $roster): ?int
    {
        return is_numeric($cell) && isset($roster[(int) $cell]) ? (int) $cell : null;
    }

    /** @return array<int, int> id siswa → indeks */
    private function rosterIds(TeachingAssignment $assignment): array
    {
        return array_flip(array_values($this->sheets->students($assignment)->map(fn (Student $s): int => $s->id)->all()));
    }

    /**
     * @param  list<string>  $errors
     */
    private function guardFailures(array $errors, int $rows): void
    {
        if ($rows > 0 && count($errors) / $rows > self::MAX_FAILED_RATIO) {
            throw ValidationException::withMessages(['file' => array_merge(
                ['Lebih dari 20% baris gagal, berkas tidak disimpan.'],
                array_slice($errors, 0, 10),
            )]);
        }
    }

    /**
     * Baris data (mulai baris 4) yang tidak kosong, dengan nomor baris Excel.
     *
     * @param  array<int, array<int, mixed>>  $sheetRows
     * @return array<int, array<int, mixed>>
     */
    private function dataRows(array $sheetRows): array
    {
        return array_filter(
            $sheetRows,
            fn (array $cells, int $line): bool => $line >= self::FIRST_DATA_ROW && array_filter($cells, fn ($c) => $c !== null && $c !== '') !== [],
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @return array<string, array<int, array<int, mixed>>> nama sheet → nomor baris → sel
     */
    private function read(string $path): array
    {
        $reader = new Reader;
        try {
            $reader->open($path);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'Berkas bukan Excel (.xlsx) yang valid.']);
        }
        $out = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $line = 0;
            foreach ($sheet->getRowIterator() as $row) {
                $line++;
                $out[$sheet->getName()][$line] = $row->toArray();
                if ($line > 1000) {
                    break;
                }
            }
        }
        $reader->close();

        return $out;
    }

    /**
     * @param  callable(Writer, Style): void  $fill
     */
    private function write(callable $fill): string
    {
        $options = new Options;
        $options->setColumnWidth(8, 1);
        $options->setColumnWidth(16, 2);
        $options->setColumnWidth(34, 3);
        $path = tempnam(sys_get_temp_dir(), 'rapor').'.xlsx';
        $writer = new Writer($options);
        $writer->openToFile($path);
        $fill($writer, (new Style)->withFontBold(true));
        $writer->close();

        return $path;
    }
}
