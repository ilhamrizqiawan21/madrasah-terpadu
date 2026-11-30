<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu slot (hari × jam pelajaran) ketika guru tidak bisa mengajar (U-16). Ditulis lewat TeacherAvailabilityService.
 *
 * @property int $id
 * @property int $user_id
 * @property int $unit_id
 * @property int $weekday
 * @property int $lesson_period_id
 * @property-read User $teacher
 * @property-read LessonPeriod $period
 */
#[Fillable(['user_id', 'unit_id', 'weekday', 'lesson_period_id'])]
class TeacherUnavailability extends Model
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
     * @return BelongsTo<LessonPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(LessonPeriod::class, 'lesson_period_id');
    }
}
