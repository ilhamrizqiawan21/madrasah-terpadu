<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\BehaviorRecordStatus;
use App\Enums\PointCategory;
use App\Enums\PointSeverity;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\Enrollment;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;

/**
 * Rekap bulanan adab siswa untuk staf (ADR-048, T-1903): jumlah & poin pelanggaran per tingkat,
 * kebaikan/prestasi, selisih poin pelanggaran dibanding bulan lalu, dan daftar perlu perhatian.
 *
 * Kueri tetap (tidak N+1), mengecualikan siswa terhapus dan catatan berstatus batal.
 */
class BehaviorMonthlyRecapService
{
    /**
     * @param  list<int>|null  $allowedClassroomIds
     * @return array{
     *     month: string,
     *     month_label: string,
     *     summary: array{
     *         students: int,
     *         violation_count: int,
     *         violation_points: int,
     *         ringan_count: int,
     *         sedang_count: int,
     *         berat_count: int,
     *         merit_count: int,
     *         merit_points: int,
     *     },
     *     attention: list<array{
     *         student_id: int,
     *         nis: string,
     *         name: string,
     *         classroom_name: string,
     *         violation_count: int,
     *         violation_points: int,
     *         berat_count: int,
     *         sedang_count: int,
     *         violation_diff: int,
     *     }>,
     *     rows: list<array{
     *         student_id: int,
     *         nis: string,
     *         name: string,
     *         unit_code: string,
     *         classroom_name: string,
     *         ringan_count: int,
     *         ringan_points: int,
     *         sedang_count: int,
     *         sedang_points: int,
     *         berat_count: int,
     *         berat_points: int,
     *         violation_count: int,
     *         violation_points: int,
     *         merit_count: int,
     *         merit_points: int,
     *         prev_violation_points: int,
     *         violation_diff: int,
     *     }>
     * }
     */
    public function build(
        string $month,
        ?int $unitId,
        ?int $classroomId,
        ?array $allowedClassroomIds = null,
    ): array {
        $start = CarbonImmutable::parse($month.'-01', AppTimezone::name())->startOfMonth();
        $nextStart = $start->addMonth();
        $prevStart = $start->subMonth();

        $empty = [
            'month' => $start->format('Y-m'),
            'month_label' => $start->translatedFormat('F Y'),
            'summary' => [
                'students' => 0,
                'violation_count' => 0,
                'violation_points' => 0,
                'ringan_count' => 0,
                'sedang_count' => 0,
                'berat_count' => 0,
                'merit_count' => 0,
                'merit_points' => 0,
            ],
            'attention' => [],
            'rows' => [],
        ];

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        if ($activeYearId === null) {
            return $empty;
        }

        $enrollments = Enrollment::query()
            ->activeStudents()
            ->with([
                'student:id,nis,name,unit_id',
                'student.unit:id,code',
                'classroom:id,unit_id,name',
            ])
            ->where('academic_year_id', $activeYearId)
            ->when($unitId !== null, fn ($q) => $q->whereHas('classroom', fn ($c) => $c->where('unit_id', $unitId)))
            ->when($classroomId !== null, fn ($q) => $q->where('classroom_id', $classroomId))
            ->when($allowedClassroomIds !== null, fn ($q) => $q->whereIn('classroom_id', $allowedClassroomIds === [] ? [-1] : $allowedClassroomIds))
            ->get();

        if ($enrollments->isEmpty()) {
            return $empty;
        }

        $studentIds = $enrollments->pluck('student_id')->unique()->values()->all();

        // Kueri 2: agregat catatan aktif bulan terpilih per siswa × kategori × tingkat keparahan.
        $currentStats = BehaviorRecord::query()
            ->toBase()
            ->leftJoin('point_rules', 'point_rules.id', '=', 'behavior_records.point_rule_id')
            ->selectRaw('behavior_records.student_id, behavior_records.category, point_rules.severity, count(*) as cnt, sum(behavior_records.points) as pts')
            ->where('behavior_records.status', BehaviorRecordStatus::Active->value)
            ->whereIn('behavior_records.student_id', $studentIds)
            ->where('behavior_records.occurred_on', '>=', $start->toDateString())
            ->where('behavior_records.occurred_on', '<', $nextStart->toDateString())
            ->groupBy('behavior_records.student_id', 'behavior_records.category', 'point_rules.severity')
            ->get();

        // Kueri 3: agregat poin pelanggaran aktif bulan sebelumnya per siswa.
        $prevViolations = BehaviorRecord::query()
            ->toBase()
            ->selectRaw('student_id, sum(points) as pts')
            ->where('status', BehaviorRecordStatus::Active->value)
            ->where('category', PointCategory::Violation->value)
            ->whereIn('student_id', $studentIds)
            ->where('occurred_on', '>=', $prevStart->toDateString())
            ->where('occurred_on', '<', $start->toDateString())
            ->groupBy('student_id')
            ->pluck('pts', 'student_id');

        /** @var array<int, array{ringan_count: int, ringan_points: int, sedang_count: int, sedang_points: int, berat_count: int, berat_points: int, merit_count: int, merit_points: int}> $byStudent */
        $byStudent = [];
        foreach ($currentStats as $stat) {
            $sid = (int) $stat->student_id;
            $byStudent[$sid] ??= [
                'ringan_count' => 0,
                'ringan_points' => 0,
                'sedang_count' => 0,
                'sedang_points' => 0,
                'berat_count' => 0,
                'berat_points' => 0,
                'merit_count' => 0,
                'merit_points' => 0,
            ];

            $cnt = (int) $stat->cnt;
            $pts = (int) $stat->pts;

            if ($stat->category === PointCategory::Violation->value) {
                $sev = is_string($stat->severity) ? $stat->severity : PointSeverity::Ringan->value;
                match ($sev) {
                    PointSeverity::Berat->value => [
                        $byStudent[$sid]['berat_count'] += $cnt,
                        $byStudent[$sid]['berat_points'] += $pts,
                    ],
                    PointSeverity::Sedang->value => [
                        $byStudent[$sid]['sedang_count'] += $cnt,
                        $byStudent[$sid]['sedang_points'] += $pts,
                    ],
                    default => [
                        $byStudent[$sid]['ringan_count'] += $cnt,
                        $byStudent[$sid]['ringan_points'] += $pts,
                    ],
                };
            } else {
                $byStudent[$sid]['merit_count'] += $cnt;
                $byStudent[$sid]['merit_points'] += $pts;
            }
        }

        $rows = [];
        $summary = $empty['summary'];
        $seenStudents = [];

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            if (isset($seenStudents[$student->id])) {
                continue;
            }
            $seenStudents[$student->id] = true;

            $s = $byStudent[$student->id] ?? [
                'ringan_count' => 0,
                'ringan_points' => 0,
                'sedang_count' => 0,
                'sedang_points' => 0,
                'berat_count' => 0,
                'berat_points' => 0,
                'merit_count' => 0,
                'merit_points' => 0,
            ];

            $violationCount = $s['ringan_count'] + $s['sedang_count'] + $s['berat_count'];
            $violationPoints = $s['ringan_points'] + $s['sedang_points'] + $s['berat_points'];
            $prevPoints = (int) ($prevViolations[$student->id] ?? 0);
            $diff = $violationPoints - $prevPoints;

            $rows[] = [
                'student_id' => $student->id,
                'nis' => $student->nis,
                'name' => $student->name,
                'unit_code' => $student->unit->code ?? '—',
                'classroom_name' => $enrollment->classroom->name,
                'ringan_count' => $s['ringan_count'],
                'ringan_points' => $s['ringan_points'],
                'sedang_count' => $s['sedang_count'],
                'sedang_points' => $s['sedang_points'],
                'berat_count' => $s['berat_count'],
                'berat_points' => $s['berat_points'],
                'violation_count' => $violationCount,
                'violation_points' => $violationPoints,
                'merit_count' => $s['merit_count'],
                'merit_points' => $s['merit_points'],
                'prev_violation_points' => $prevPoints,
                'violation_diff' => $diff,
            ];

            $summary['students']++;
            $summary['violation_count'] += $violationCount;
            $summary['violation_points'] += $violationPoints;
            $summary['ringan_count'] += $s['ringan_count'];
            $summary['sedang_count'] += $s['sedang_count'];
            $summary['berat_count'] += $s['berat_count'];
            $summary['merit_count'] += $s['merit_count'];
            $summary['merit_points'] += $s['merit_points'];
        }

        usort($rows, static function (array $a, array $b): int {
            $cmp = $b['violation_points'] <=> $a['violation_points'];
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp($a['name'], $b['name']);
        });

        $attention = [];
        foreach ($rows as $row) {
            if ($row['violation_points'] <= 0 || count($attention) >= 10) {
                continue;
            }

            $attention[] = [
                'student_id' => $row['student_id'],
                'nis' => $row['nis'],
                'name' => $row['name'],
                'classroom_name' => $row['classroom_name'],
                'violation_count' => $row['violation_count'],
                'violation_points' => $row['violation_points'],
                'berat_count' => $row['berat_count'],
                'sedang_count' => $row['sedang_count'],
                'violation_diff' => $row['violation_diff'],
            ];
        }

        return [
            'month' => $start->format('Y-m'),
            'month_label' => $start->translatedFormat('F Y'),
            'summary' => $summary,
            'attention' => $attention,
            'rows' => $rows,
        ];
    }

    /**
     * @return list<string>
     */
    public function exportHeaders(): array
    {
        return [
            'NIS',
            'Nama Siswa',
            'Kelas',
            'Ringan (Kej/Poin)',
            'Sedang (Kej/Poin)',
            'Berat (Kej/Poin)',
            'Total Pelanggaran',
            'Kebaikan & Prestasi',
            'Selisih Bulan Lalu',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<list<string|int>>
     */
    public function exportRows(array $rows): array
    {
        return array_map(static function (array $r): array {
            $diff = (int) $r['violation_diff'];
            $diffLabel = $diff > 0 ? "+{$diff}" : (string) $diff;

            return [
                (string) $r['nis'],
                (string) $r['name'],
                (string) $r['classroom_name'],
                "{$r['ringan_count']} / {$r['ringan_points']}",
                "{$r['sedang_count']} / {$r['sedang_points']}",
                "{$r['berat_count']} / {$r['berat_points']}",
                (int) $r['violation_points'],
                (int) $r['merit_points'],
                $diffLabel,
            ];
        }, $rows);
    }
}
