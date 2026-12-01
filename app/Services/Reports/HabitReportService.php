<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\HabitItem;
use App\Models\HabitLog;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan mutabaah per periode: kepatuhan per siswa (build) dan grafik tren serta per item (charts).
 */
class HabitReportService
{
    /**
     * @return array{
     *     headers: list<string>,
     *     rows: list<array<string, string|int|float>>,
     *     summary: array{total_logs: int, verified_logs: int, active_items: int, active_students: int}
     * }
     */
    public function build(
        string $mode,
        ?int $unitId,
        ?int $classroomId,
        string $dateFrom,
        string $dateTo,
    ): array {
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $studentFilter = $this->studentScope($unitId, $classroomId, $activeYearId);

        $activeStudents = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->tap($studentFilter)
            ->count();

        $logs = HabitLog::query()
            ->with(['item:id,name,aspect', 'student:id,unit_id'])
            ->where('done', true)
            ->whereBetween('log_date', [$dateFrom, $dateTo.' 23:59:59'])
            ->whereHas('student', $studentFilter)
            ->get();

        $items = HabitItem::query()
            ->where('is_active', true)
            ->when($unitId !== null, fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->whereNull('unit_id')->orWhere('unit_id', $unitId)))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'aspect']);

        $summary = [
            'total_logs' => $logs->count(),
            'verified_logs' => $logs->where('verification', 'verified')->count(),
            'active_items' => $items->count(),
            'active_students' => $activeStudents,
        ];

        $result = $mode === 'classroom'
            ? $this->byClassroom($unitId, $classroomId, $activeYearId, $logs)
            : $this->byItem($items, $logs, $activeStudents);

        return [
            'headers' => $result['headers'],
            'rows' => $result['rows'],
            'summary' => $summary,
        ];
    }

    /**
     * Data grafik: tingkat kepatuhan harian (ceklis selesai ÷ ceklis yang seharusnya, yaitu siswa
     * aktif × item aktif yang berlaku untuk unitnya) dan kepatuhan per item sepanjang periode.
     *
     * @return array{
     *     trend: list<array{date: string, value: int}>,
     *     items: list<array{name: string, done: int, expected: int}>,
     *     active_students: int
     * }
     */
    public function charts(?int $unitId, ?int $classroomId, string $dateFrom, string $dateTo): array
    {
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $studentFilter = $this->studentScope($unitId, $classroomId, $activeYearId);

        $studentUnits = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->tap($studentFilter)
            ->pluck('unit_id');

        $items = HabitItem::query()
            ->where('is_active', true)
            ->when($unitId !== null, fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->whereNull('unit_id')->orWhere('unit_id', $unitId)))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'unit_id']);

        $from = CarbonImmutable::parse($dateFrom);
        $to = CarbonImmutable::parse($dateTo);
        if ($studentUnits->isEmpty() || $items->isEmpty() || $to->lessThan($from) || $from->diffInDays($to) > 366) {
            return ['trend' => [], 'items' => [], 'active_students' => $studentUnits->count()];
        }

        // Ceklis yang seharusnya per hari: tiap siswa × item umum + item unitnya.
        $general = $items->whereNull('unit_id')->count();
        $perUnit = $items->whereNotNull('unit_id')->countBy('unit_id');
        $expected = $studentUnits->sum(fn (?int $unit): int => $general + (int) $perUnit->get($unit, 0));

        $logs = HabitLog::query()
            ->where('done', true)
            ->whereIn('habit_item_id', $items->pluck('id'))
            ->whereBetween('log_date', [$dateFrom, $dateTo.' 23:59:59'])
            // Sama dengan penyebut (rombel siswa yang masih ada): siswa terhapus tidak ikut dihitung.
            ->whereHas('student', fn (Builder $q) => $q->whereNull('students.deleted_at')->where('status', StudentStatus::Active->value)->tap($studentFilter))
            ->get(['student_id', 'habit_item_id', 'log_date']);

        $doneByDay = $logs->countBy(fn (HabitLog $log): string => $log->log_date->toDateString());
        $trend = [];
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $done = (int) $doneByDay->get($day->toDateString(), 0);
            $trend[] = [
                'date' => $day->toDateString(),
                'value' => $expected > 0 ? (int) min(100, round($done / $expected * 100)) : 0,
            ];
        }

        $days = count($trend);
        $studentsPerUnit = $studentUnits->countBy();
        $doneByItem = $logs->countBy('habit_item_id');
        $itemRows = array_values($items
            ->map(fn (HabitItem $item): array => [
                'name' => $item->name,
                'done' => (int) $doneByItem->get($item->id, 0),
                'expected' => $days * ($item->unit_id === null ? $studentUnits->count() : (int) $studentsPerUnit->get($item->unit_id, 0)),
            ])
            ->filter(fn (array $row): bool => $row['expected'] > 0)
            ->sortByDesc(fn (array $row): float => $row['done'] / $row['expected'])
            ->all());

        return ['trend' => $trend, 'items' => $itemRows, 'active_students' => $studentUnits->count()];
    }

    /**
     * @param  Collection<int, HabitItem>  $items
     * @param  Collection<int, HabitLog>  $logs
     * @return array{headers: list<string>, rows: list<array<string, string|int|float>>}
     */
    private function byItem(Collection $items, Collection $logs, int $activeStudents): array
    {
        $logsByItem = $logs->groupBy('habit_item_id');
        $rows = [];

        foreach ($items as $item) {
            $itemLogs = $logsByItem->get($item->id, collect());
            $uniqueStudents = $itemLogs->pluck('student_id')->unique()->count();
            $verified = $itemLogs->where('verification', 'verified')->count();
            $pct = $activeStudents > 0 ? round(($uniqueStudents / $activeStudents) * 100, 1) : 0.0;

            $rows[] = [
                'id' => $item->id,
                'item_name' => $item->name,
                'category' => $item->aspect->label(),
                'total_done' => $itemLogs->count(),
                'verified' => $verified,
                'unique_students' => $uniqueStudents,
                'coverage_pct' => $pct.'%',
            ];
        }

        return [
            'headers' => ['Item Pembiasaan', 'Kategori', 'Total Ceklis', 'Terverifikasi', 'Siswa Melaksanakan', 'Cakupan Siswa'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  Collection<int, HabitLog>  $logs
     * @return array{headers: list<string>, rows: list<array<string, string|int|float>>}
     */
    private function byClassroom(?int $unitId, ?int $classroomId, ?int $activeYearId, Collection $logs): array
    {
        $classrooms = Classroom::query()
            ->with('unit:id,code')
            ->where('is_active', true)
            ->when($activeYearId !== null, fn (Builder $q) => $q->where('academic_year_id', $activeYearId))
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($classroomId !== null, fn (Builder $q) => $q->whereKey($classroomId))
            ->orderBy('grade')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'name']);

        $enrollmentsByClass = Enrollment::query()
            ->activeStudents()
            ->when($activeYearId !== null, fn (Builder $q) => $q->where('academic_year_id', $activeYearId))
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->get(['student_id', 'classroom_id'])
            ->groupBy('classroom_id');

        $logsByStudent = $logs->groupBy('student_id');
        $rows = [];

        foreach ($classrooms as $classroom) {
            $studentIds = $enrollmentsByClass->get($classroom->id, collect())->pluck('student_id');
            $classLogs = $studentIds->flatMap(fn (int $id) => $logsByStudent->get($id, collect()));
            $studentCount = $studentIds->count();
            $totalDone = $classLogs->count();
            $verified = $classLogs->where('verification', 'verified')->count();
            $avgPerStudent = $studentCount > 0 ? round($totalDone / $studentCount, 1) : 0.0;

            $rows[] = [
                'id' => $classroom->id,
                'unit_code' => $classroom->unit->code ?? '-',
                'classroom_name' => $classroom->name,
                'student_count' => $studentCount,
                'total_done' => $totalDone,
                'verified' => $verified,
                'avg_per_student' => $avgPerStudent,
            ];
        }

        return [
            'headers' => ['Unit', 'Rombel', 'Siswa', 'Total Ceklis', 'Terverifikasi', 'Rata-rata per Siswa'],
            'rows' => $rows,
        ];
    }

    /**
     * @return \Closure(Builder<Student>): void
     */
    private function studentScope(?int $unitId, ?int $classroomId, ?int $activeYearId): \Closure
    {
        return function (Builder $q) use ($unitId, $classroomId, $activeYearId): void {
            $q->when($unitId !== null, fn (Builder $s) => $s->where('unit_id', $unitId))
                ->when($classroomId !== null, function (Builder $s) use ($classroomId, $activeYearId): void {
                    $s->whereHas('enrollments', fn (Builder $e) => $e
                        ->where('classroom_id', $classroomId)
                        ->when($activeYearId !== null, fn (Builder $y) => $y->where('academic_year_id', $activeYearId)));
                });
        };
    }
}
