<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Enums\LessonPeriodKind;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\TeacherUnavailability;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use Illuminate\Support\Collection;

/**
 * Pemeriksa jadwal satu unit × tahun ajaran (U-16 / T-1705). Hanya membaca; jumlah kueri tetap.
 * Server adalah sumber kebenaran: halaman jadwal menampilkan hasil ini setelah setiap simpan.
 *
 * Tingkat: error (harus dibereskan), warning (boleh, tetapi perlu ditinjau), info.
 *
 * @phpstan-type Issue array{level: 'error'|'warning'|'info', code: string, message: string, weekday: int|null, period_id: int|null, classroom_id: int|null}
 * @phpstan-type Load array{assignment_id: int, teacher_id: int, teacher: string, subject_id: int, subject: string, classroom_id: int, classroom: string, target: int|null, placed: int, remaining: int|null}
 */
final class LessonScheduleChecker
{
    public function __construct(private readonly LessonScheduleService $schedule) {}

    /**
     * @return array{issues: list<Issue>, loads: list<Load>, summary: array{errors: int, warnings: int, infos: int}}
     */
    public function check(Unit $unit, int $academicYearId): array
    {
        $classrooms = Classroom::query()->where('unit_id', $unit->id)->where('academic_year_id', $academicYearId)
            ->get(['id', 'name'])->keyBy('id');
        $periods = LessonPeriod::query()->where('unit_id', $unit->id)->get();
        $cells = LessonSchedule::query()
            ->with(['teachers:id,name', 'subject:id,name', 'room:id,name'])
            ->whereIn('classroom_id', $classrooms->keys())
            ->get();
        $assignments = TeachingAssignment::query()
            ->with(['teacher:id,name', 'subject:id,name'])
            ->whereIn('classroom_id', $classrooms->keys())
            ->where('academic_year_id', $academicYearId)
            ->get();
        $unavailable = TeacherUnavailability::query()->where('unit_id', $unit->id)->get(['user_id', 'weekday', 'lesson_period_id'])
            ->map(fn (TeacherUnavailability $u): string => $u->user_id.'-'.$u->weekday.'-'.$u->lesson_period_id)
            ->flip();

        $days = $this->schedule->schoolDays($unit);
        $periodsById = $periods->keyBy('id');
        $dayPeriodIds = collect($days)->map(fn (string $l, int $day): array => LessonScheduleService::periodsForDay($periods, $day)
            ->filter(fn (LessonPeriod $p): bool => $p->kind === LessonPeriodKind::Lesson)->pluck('id')->all());

        $issues = [];
        $where = fn (LessonSchedule $c): string => ($days[$c->weekday] ?? "hari {$c->weekday}").' '.($periodsById->has($c->lesson_period_id) ? $periodsById[$c->lesson_period_id]->name : '');
        $classroomName = fn (int $id): string => $classrooms->has($id) ? $classrooms[$id]->name : '';

        // 1. Sel di slot yang tidak berlaku lagi (hari libur baru, slot diganti jenis/harinya).
        foreach ($cells as $cell) {
            if (! in_array($cell->lesson_period_id, $dayPeriodIds->get($cell->weekday, []), true)) {
                $issues[] = $this->issue('error', 'invalid_slot', "{$classroomName($cell->classroom_id)}: {$cell->subject->name} di {$where($cell)} berada di slot yang tidak berlaku. Pindahkan atau kosongkan.", $cell);
            }
        }

        // 2. Bentrok guru & ruang. Mapel sama di slot sama = kelas paralel yang digabung, bukan bentrok.
        foreach ($cells->groupBy(fn (LessonSchedule $c): string => $c->weekday.'-'.$c->lesson_period_id) as $slotCells) {
            if ($slotCells->count() < 2) {
                continue;
            }
            $this->clashes($slotCells, fn (LessonSchedule $c): array => $c->teachers->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all(), function (int $teacherId, Collection $group) use (&$issues, $where, $classroomName): void {
                $name = $group->first()->teachers->firstWhere('id', $teacherId)?->name;
                $issues[] = $this->issue('error', 'teacher_clash', "{$name} mengajar ".$group->map(fn (LessonSchedule $c): string => $classroomName($c->classroom_id))->implode(' dan ')." bersamaan ({$where($group->first())}).", $group->first());
            });
            $this->clashes($slotCells, fn (LessonSchedule $c): array => $c->room_id === null ? [] : [$c->room_id], function (int $roomId, Collection $group) use (&$issues, $where, $classroomName): void {
                $issues[] = $this->issue('error', 'room_clash', "Ruang {$group->first()->room?->name} dipakai ".$group->map(fn (LessonSchedule $c): string => $classroomName($c->classroom_id))->implode(' dan ')." bersamaan ({$where($group->first())}).", $group->first());
            });
        }

        // 3. Guru di jam yang ditandai tidak bisa.
        foreach ($cells as $cell) {
            foreach ($cell->teachers as $teacher) {
                if ($unavailable->has($teacher->id.'-'.$cell->weekday.'-'.$cell->lesson_period_id)) {
                    $issues[] = $this->issue('warning', 'teacher_unavailable', "{$teacher->name} ditandai tidak bisa mengajar {$where($cell)} ({$classroomName($cell->classroom_id)}).", $cell);
                }
            }
        }

        // 4. Beban per penugasan: jam terpasang = sel rombel & mapel itu yang memuat guru tersebut.
        $placed = [];
        foreach ($cells as $cell) {
            foreach ($cell->teachers as $teacher) {
                $key = $teacher->id.'-'.$cell->subject_id.'-'.$cell->classroom_id;
                $placed[$key] = ($placed[$key] ?? 0) + 1;
            }
        }
        $loads = [];
        foreach ($assignments->sortBy([fn ($a) => $classroomName($a->classroom_id), fn ($a) => $a->subject->name]) as $a) {
            $count = $placed[$a->user_id.'-'.$a->subject_id.'-'.$a->classroom_id] ?? 0;
            $target = $a->periods_per_week;
            $loads[] = [
                'assignment_id' => $a->id, 'teacher_id' => $a->user_id, 'teacher' => $a->teacher->name,
                'subject_id' => $a->subject_id, 'subject' => $a->subject->name,
                'classroom_id' => $a->classroom_id, 'classroom' => $classroomName($a->classroom_id),
                'target' => $target, 'placed' => $count, 'remaining' => $target === null ? null : $target - $count,
            ];
            if ($target !== null && $count !== $target) {
                $issues[] = [
                    'level' => 'warning', 'code' => $count < $target ? 'load_under' : 'load_over',
                    'message' => "{$a->subject->name} {$classroomName($a->classroom_id)} ({$a->teacher->name}): {$count} dari {$target} jam".($count < $target ? ', kurang '.($target - $count).'.' : ', lebih '.($count - $target).'.'),
                    'weekday' => null, 'period_id' => null, 'classroom_id' => $a->classroom_id,
                ];
            }
        }

        // 5. Sel tanpa penugasan yang cocok (guru × mapel × rombel).
        $assigned = $assignments->map(fn (TeachingAssignment $a): string => $a->user_id.'-'.$a->subject_id.'-'.$a->classroom_id)->flip();
        foreach ($cells as $cell) {
            foreach ($cell->teachers as $teacher) {
                if (! $assigned->has($teacher->id.'-'.$cell->subject_id.'-'.$cell->classroom_id)) {
                    $issues[] = $this->issue('info', 'no_assignment', "{$teacher->name} belum ditugaskan mengajar {$cell->subject->name} di {$classroomName($cell->classroom_id)} ({$where($cell)}).", $cell);
                }
            }
        }

        $rank = ['error' => 0, 'warning' => 1, 'info' => 2];
        usort($issues, fn (array $x, array $y): int => [$rank[$x['level']], $x['weekday'] ?? 0, $x['classroom_id'] ?? 0] <=> [$rank[$y['level']], $y['weekday'] ?? 0, $y['classroom_id'] ?? 0]);
        $counts = array_count_values(array_column($issues, 'level'));

        return [
            'issues' => $issues,
            'loads' => $loads,
            'summary' => ['errors' => $counts['error'] ?? 0, 'warnings' => $counts['warning'] ?? 0, 'infos' => $counts['info'] ?? 0],
        ];
    }

    /**
     * Mengelompokkan sel satu slot per kunci (guru/ruang); bentrok bila dipakai lebih dari satu mapel.
     *
     * @param  Collection<int, LessonSchedule>  $slotCells
     * @param  callable(LessonSchedule): array<int, int>  $keys
     * @param  callable(int, Collection<int, LessonSchedule>): void  $report
     */
    private function clashes(Collection $slotCells, callable $keys, callable $report): void
    {
        $byKey = [];
        foreach ($slotCells as $cell) {
            foreach ($keys($cell) as $key) {
                $byKey[$key][] = $cell;
            }
        }
        foreach ($byKey as $key => $group) {
            $group = collect($group);
            if ($group->count() > 1 && $group->pluck('subject_id')->unique()->count() > 1) {
                $report((int) $key, $group->values());
            }
        }
    }

    /**
     * @param  'error'|'warning'|'info'  $level
     * @return Issue
     */
    private function issue(string $level, string $code, string $message, LessonSchedule $cell): array
    {
        return ['level' => $level, 'code' => $code, 'message' => $message, 'weekday' => $cell->weekday, 'period_id' => $cell->lesson_period_id, 'classroom_id' => $cell->classroom_id];
    }
}
