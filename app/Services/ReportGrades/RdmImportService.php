<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\ReportTerm;
use App\Models\AssessmentScope;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Impor nilai dari berkas template RDM yang sudah diisi (ADR-080): sheet `SUM n` (sumatif) dan
 * `STS`/`SAS`/`SAT` (tes), kolom No | ID Siswa | NIS | Nisn | Nama | Nilai. Siswa dicocokkan lewat
 * NISN (cadangan NIS), bukan token ID RDM. Sel nilai kosong tidak menghapus nilai yang sudah ada.
 * Penyimpanan lewat GradeEntryService, jadi aturan kirim/kunci dan audit tetap berlaku. Mode periksa
 * (`commit = false`) menjalankan seluruh proses lalu membatalkan transaksinya.
 *
 * @phpstan-type SheetReport array{name: string, kind: string, rows: int, filled: int, unmatched: int, action: string}
 * @phpstan-type RdmResult array{committed: bool, saved: int, created: int, sheets: list<SheetReport>, errors: list<string>, warnings: list<string>}
 */
final class RdmImportService
{
    private const float MAX_FAILED_RATIO = 0.2;

    private const int MAX_ROWS = 600;

    public function __construct(
        private readonly GradeSheetBuilder $sheets,
        private readonly GradeEntryService $entries,
    ) {}

    /**
     * @return RdmResult
     */
    public function import(User $actor, TeachingAssignment $assignment, string $path, ReportTerm $term, bool $commit): array
    {
        $assignment->loadMissing(['subject:id,name', 'classroom:id,name']);
        $roster = $this->roster($assignment);
        $errors = [];
        $warnings = [];
        $reports = [];
        $plans = [];
        $rowTotal = 0;
        $failed = 0;

        foreach ($this->read($path) as $name => $lines) {
            $kind = $this->kind($name);
            if ($kind === null) {
                $warnings[] = "Sheet \"{$name}\" dilewati (bukan SUM, STS, SAS, atau SAT).";

                continue;
            }
            $layout = $this->layout($lines);
            if ($layout === null) {
                $errors[] = "Sheet \"{$name}\": tabel No / Nisn / Nama / Nilai tidak ditemukan.";
                $failed++;
                $rowTotal++;

                continue;
            }
            $warnings = [...$warnings, ...$this->classWarning($name, $lines, $assignment)];

            $scores = [];
            $rows = 0;
            $unmatched = 0;
            foreach ($lines as $line => $cells) {
                if ($line <= $layout['header'] || ! $this->hasContent($cells, $layout)) {
                    continue;
                }
                $rows++;
                $id = $this->match($cells, $layout, $roster);
                if ($id === null) {
                    $unmatched++;
                    $errors[] = "{$name} baris {$line}: siswa tidak ada di kelas ini (NISN ".($this->text($cells[$layout['nisn']] ?? null) ?: '-').').';

                    continue;
                }
                $value = $this->score($cells[$layout['score']] ?? null);
                if ($value === false) {
                    $unmatched++;
                    $errors[] = "{$name} baris {$line}: nilai harus angka 0–100.";

                    continue;
                }
                if ($value !== null) {
                    $scores[$id] = $value;
                }
            }
            $rowTotal += $rows;
            $failed += $unmatched;

            $report = ['name' => $name, 'kind' => $kind['label'], 'rows' => $rows, 'filled' => count($scores), 'unmatched' => $unmatched, 'action' => 'Tidak ada nilai, dilewati'];
            if ($scores !== []) {
                $plans[] = ['kind' => $kind, 'lines' => $lines, 'layout' => $layout, 'scores' => $scores, 'report' => count($reports), 'name' => $name];
            }
            $reports[] = $report;
        }

        if ($rowTotal > 0 && $failed / $rowTotal > self::MAX_FAILED_RATIO) {
            throw ValidationException::withMessages(['file' => array_merge(
                ['Lebih dari 20% baris tidak cocok dengan siswa kelas ini. Pastikan berkas RDM milik kelas dan mapel yang benar.'],
                array_slice($errors, 0, 8),
            )]);
        }
        if ($plans === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ada nilai yang bisa dibaca. Isi kolom Nilai pada sheet SUM, STS, SAS, atau SAT lalu unggah lagi.']);
        }

        usort($plans, fn (array $a, array $b): int => [$a['kind']['type'] === 'sum' ? 0 : 1, $a['kind']['n'] ?? 0] <=> [$b['kind']['type'] === 'sum' ? 0 : 1, $b['kind']['n'] ?? 0]);

        $saved = 0;
        $created = 0;
        $actions = [];
        DB::beginTransaction();
        try {
            $existing = AssessmentScope::query()->with('sourceAssignment:id,title,report_scope_id')->where('teaching_assignment_id', $assignment->id)->get();
            foreach ($plans as $plan) {
                $scores = $plan['scores'];
                if ($plan['kind']['type'] === 'test') {
                    $entries = [];
                    foreach ($scores as $studentId => $value) {
                        $entries[] = ['student_id' => $studentId, 'scores' => [], 'test' => $value];
                    }
                    $this->entries->saveScores($actor, $assignment, $plan['kind']['term'], $entries);
                    $actions[$plan['report']] = 'Nilai tes '.$plan['kind']['label'].' diperbarui';
                } else {
                    $scope = $existing->first(fn (AssessmentScope $s): bool => $s->sequence === $plan['kind']['n']);
                    if ($scope === null) {
                        $data = [
                            'summary' => $this->summary($plan['lines'], $plan['kind']['n']),
                            'kktp' => $this->kktp($plan['lines'], $assignment),
                            'include_in_mid' => $term === ReportTerm::Mid,
                            'learning_objective_id' => null,
                        ];
                        $scope = $this->entries->saveScopeWithScores($actor, $assignment, null, $data, $scores);
                        $existing->push($scope);
                        $created++;
                        $actions[$plan['report']] = "SUM {$scope->sequence} baru dibuat";
                        if ($scope->sequence !== $plan['kind']['n']) {
                            $warnings[] = "Sheet \"{$plan['name']}\" disimpan sebagai SUM {$scope->sequence} karena SUM sebelumnya belum ada.";
                        }
                    } elseif ($scope->sourceAssignment !== null) {
                        $warnings[] = "Sheet \"{$plan['name']}\" dilewati: SUM {$scope->sequence} berasal dari tugas \"{$scope->sourceAssignment->title}\".";
                        $actions[$plan['report']] = 'Dilewati (nilai berasal dari tugas)';

                        continue;
                    } else {
                        $entries = [];
                        foreach ($scores as $studentId => $value) {
                            $entries[] = ['student_id' => $studentId, 'scores' => [$scope->id => $value]];
                        }
                        $this->entries->saveScores($actor, $assignment, $term, $entries);
                        $actions[$plan['report']] = "SUM {$scope->sequence} diperbarui";
                    }
                }
                $saved += count($scores);
            }
            $commit ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $sheets = [];
        foreach ($reports as $index => $report) {
            $sheets[] = ['name' => $report['name'], 'kind' => $report['kind'], 'rows' => $report['rows'], 'filled' => $report['filled'], 'unmatched' => $report['unmatched'], 'action' => $actions[$index] ?? $report['action']];
        }

        return ['committed' => $commit, 'saved' => $saved, 'created' => $created, 'sheets' => $sheets, 'errors' => $errors, 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * @return array{type: 'sum'|'test', n: int|null, term: ReportTerm|null, label: string}|null
     */
    private function kind(string $sheetName): ?array
    {
        $name = trim($sheetName);
        if (preg_match('/^SUM\s*(\d+)$/i', $name, $m) === 1) {
            return ['type' => 'sum', 'n' => (int) $m[1], 'term' => null, 'label' => 'SUM '.(int) $m[1]];
        }
        if (preg_match('/^(STS|SAS|SAT)\s*\d*$/i', $name, $m) === 1) {
            $code = strtoupper($m[1]);

            return ['type' => 'test', 'n' => null, 'term' => $code === 'STS' ? ReportTerm::Mid : ReportTerm::Final, 'label' => $code];
        }

        return null;
    }

    /**
     * Baris header tabel (berisi "Nilai" dan "Nisn"/"Nama") dan indeks kolomnya.
     *
     * @param  array<int, array<int, mixed>>  $lines
     * @return array{header: int, nisn: int, nis: int|null, name: int|null, score: int}|null
     */
    private function layout(array $lines): ?array
    {
        foreach ($lines as $line => $cells) {
            if ($line > 15) {
                break;
            }
            $labels = array_map(fn (mixed $c): string => mb_strtolower($this->text($c)), $cells);
            $score = array_search('nilai', $labels, true);
            $nisn = array_search('nisn', $labels, true);
            if ($score === false || $nisn === false) {
                continue;
            }
            $nis = array_search('nis', $labels, true);
            $name = array_search('nama', $labels, true);

            return ['header' => $line, 'nisn' => (int) $nisn, 'nis' => $nis === false ? null : (int) $nis, 'name' => $name === false ? null : (int) $name, 'score' => (int) $score];
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array{header: int, nisn: int, nis: int|null, name: int|null, score: int}  $layout
     */
    private function hasContent(array $cells, array $layout): bool
    {
        foreach ([$layout['nisn'], $layout['nis'], $layout['name'], $layout['score']] as $column) {
            if ($column !== null && $this->text($cells[$column] ?? null) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array{header: int, nisn: int, nis: int|null, name: int|null, score: int}  $layout
     * @param  array{nisn: array<string, int>, nis: array<string, int>}  $roster
     */
    private function match(array $cells, array $layout, array $roster): ?int
    {
        $nisn = $this->digits($this->text($cells[$layout['nisn']] ?? null));
        if ($nisn !== '' && isset($roster['nisn'][$nisn])) {
            return $roster['nisn'][$nisn];
        }
        $nis = $layout['nis'] === null ? '' : $this->digits($this->text($cells[$layout['nis']] ?? null));

        return $nis !== '' ? ($roster['nis'][$nis] ?? null) : null;
    }

    /** @return array{nisn: array<string, int>, nis: array<string, int>} */
    private function roster(TeachingAssignment $assignment): array
    {
        $roster = ['nisn' => [], 'nis' => []];
        foreach ($this->sheets->students($assignment) as $student) {
            /** @var Student $student */
            $nisn = $this->digits((string) $student->nisn);
            $nis = $this->digits((string) $student->nis);
            if ($nisn !== '') {
                $roster['nisn'][$nisn] = $student->id;
            }
            if ($nis !== '') {
                $roster['nis'][$nis] = $student->id;
            }
        }

        return $roster;
    }

    /** Hanya angka, tanpa nol di depan (Excel sering membuang nol NISN). */
    private function digits(string $value): string
    {
        return ltrim((string) preg_replace('/\D/', '', $value), '0');
    }

    /** @return string|false|null "85.00", null bila kosong, false bila bukan angka 0–100 */
    private function score(mixed $cell): string|false|null
    {
        $value = $this->text($cell);
        if ($value === '') {
            return null;
        }
        $value = str_replace(',', '.', $value);
        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 100) {
            return false;
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function text(mixed $cell): string
    {
        if ($cell === null || $cell instanceof \DateTimeInterface) {
            return '';
        }
        if (is_float($cell) && floor($cell) === $cell && abs($cell) < 1e15) {
            return sprintf('%.0f', $cell);
        }

        return is_scalar($cell) ? trim((string) $cell) : '';
    }

    /**
     * @param  array<int, array<int, mixed>>  $lines
     * @return list<string>
     */
    private function classWarning(string $sheet, array $lines, TeachingAssignment $assignment): array
    {
        foreach ($lines as $line => $cells) {
            if ($line > 5) {
                break;
            }
            foreach ($cells as $i => $cell) {
                if (mb_strtolower(rtrim($this->text($cell), ': ')) !== 'kelas/mapel') {
                    continue;
                }
                foreach (array_slice($cells, $i + 1) as $value) {
                    $found = $this->text($value);
                    if ($found === '') {
                        continue;
                    }
                    $expected = $assignment->classroom->name.'/'.$assignment->subject->name;
                    $norm = fn (string $s): string => (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));

                    return $norm($found) === $norm($expected) ? [] : ["Sheet \"{$sheet}\" berlabel \"{$found}\", sedangkan penugasan ini \"{$expected}\". Nilai tetap dicocokkan lewat NISN."];
                }
            }
        }

        return [];
    }

    /** @param  array<int, array<int, mixed>>  $lines */
    private function summary(array $lines, int $n): string
    {
        $topic = $this->labelled($lines, 'materi');

        return $topic !== '' ? mb_substr($topic, 0, 500) : "Sumatif {$n} (impor RDM)";
    }

    /** @param  array<int, array<int, mixed>>  $lines */
    private function kktp(array $lines, TeachingAssignment $assignment): int
    {
        $value = $this->labelled($lines, 'kktp');

        return is_numeric($value) ? max(1, min(100, (int) $value)) : $this->sheets->config($assignment)['kktp'];
    }

    /**
     * Nilai sel pertama yang terisi di kanan label baris awal ("Materi", "KKTP").
     *
     * @param  array<int, array<int, mixed>>  $lines
     */
    private function labelled(array $lines, string $label): string
    {
        foreach ($lines as $line => $cells) {
            if ($line > 8) {
                break;
            }
            if (mb_strtolower($this->text($cells[0] ?? null)) !== $label) {
                continue;
            }
            foreach (array_slice($cells, 1) as $cell) {
                if ($this->text($cell) !== '') {
                    return $this->text($cell);
                }
            }
        }

        return '';
    }

    /**
     * @return array<string, array<int, array<int, mixed>>> nama sheet → nomor baris Excel → sel
     */
    private function read(string $path): array
    {
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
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
                if ($line >= self::MAX_ROWS) {
                    break;
                }
            }
        }
        $reader->close();

        return $out;
    }
}
