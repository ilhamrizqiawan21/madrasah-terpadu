<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Guru pada satu sel jadwal (team teaching, U-16). Ditulis hanya lewat LessonScheduleService.
 *
 * @property int $id
 * @property int $lesson_schedule_id
 * @property int $user_id
 * @property int $weekday
 * @property int $lesson_period_id
 * @property-read User $teacher
 * @property-read LessonSchedule $schedule
 */
#[Fillable(['lesson_schedule_id', 'user_id', 'weekday', 'lesson_period_id'])]
class LessonScheduleTeacher extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<LessonSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(LessonSchedule::class, 'lesson_schedule_id');
    }
}
