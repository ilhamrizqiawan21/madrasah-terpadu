<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Enums\LessonPeriodKind;
use App\Models\LessonPeriod;
use App\Models\TeacherUnavailability;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ketersediaan guru per unit (U-16 / T-1702). Menyimpan slot "tidak bisa"; menempatkan guru di slot itu
 * tetap diizinkan tetapi menjadi peringatan di pemeriksa jadwal.
 */
final class TeacherAvailabilityService
{
    public function __construct(private readonly AuditLogger $audit, private readonly LessonScheduleService $schedule) {}

    /**
     * Mengganti seluruh slot "tidak bisa" seorang guru di satu unit.
     *
     * @param  list<array{weekday: int, lesson_period_id: int}>  $slots
     */
    public function replace(User $teacher, Unit $unit, array $slots, User $actor): int
    {
        $days = $this->schedule->schoolDays($unit);
        $periods = LessonPeriod::query()->where('unit_id', $unit->id)->get();

        $clean = [];
        foreach ($slots as $slot) {
            $weekday = $slot['weekday'];
            $valid = array_key_exists($weekday, $days) && LessonScheduleService::periodsForDay($periods, $weekday)
                ->contains(fn (LessonPeriod $p): bool => $p->id === $slot['lesson_period_id'] && $p->kind === LessonPeriodKind::Lesson);
            if (! $valid) {
                throw ValidationException::withMessages(['slots' => 'Ada slot yang bukan jam pelajaran unit ini.']);
            }
            $clean[$weekday.'-'.$slot['lesson_period_id']] = ['weekday' => $weekday, 'lesson_period_id' => $slot['lesson_period_id']];
        }

        return DB::transaction(function () use ($teacher, $unit, $clean, $actor): int {
            $before = TeacherUnavailability::query()->where('user_id', $teacher->id)->where('unit_id', $unit->id)->count();
            TeacherUnavailability::query()->where('user_id', $teacher->id)->where('unit_id', $unit->id)->delete();
            foreach ($clean as $slot) {
                TeacherUnavailability::query()->create(['user_id' => $teacher->id, 'unit_id' => $unit->id, ...$slot]);
            }
            $this->audit->record('teacher_availability.updated', $teacher, ['unit_id' => $unit->id, 'slots' => $before], ['unit_id' => $unit->id, 'slots' => count($clean)], $actor->id);

            return count($clean);
        });
    }

    public function isUnavailable(int $teacherId, int $weekday, int $periodId): bool
    {
        return TeacherUnavailability::query()
            ->where('user_id', $teacherId)->where('weekday', $weekday)->where('lesson_period_id', $periodId)
            ->exists();
    }
}
