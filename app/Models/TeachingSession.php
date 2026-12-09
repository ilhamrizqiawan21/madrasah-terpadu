<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu JP bertanggal untuk satu guru asal (ADR-074). Dibuat hanya saat ada tindakan.
 *
 * @property int $id
 * @property int|null $lesson_schedule_id
 * @property CarbonImmutable $session_date
 * @property int $classroom_id
 * @property int $subject_id
 * @property int $lesson_period_id
 * @property int $original_teacher_id
 * @property int|null $actual_teacher_id
 * @property string $status taught|substituted|absent|open
 * @property CarbonImmutable|null $released_at
 * @property CarbonImmutable|null $claimed_at
 * @property int|null $recorded_by
 * @property string|null $note
 * @property-read Classroom $classroom
 * @property-read Subject $subject
 * @property-read LessonPeriod $period
 * @property-read User $originalTeacher
 * @property-read User|null $actualTeacher
 */
#[Fillable([
    'lesson_schedule_id', 'session_date', 'classroom_id', 'subject_id', 'lesson_period_id', 'original_teacher_id',
    'actual_teacher_id', 'status', 'released_at', 'claimed_at', 'recorded_by', 'note',
])]
class TeachingSession extends Model
{
    public const string TAUGHT = 'taught';

    public const string SUBSTITUTED = 'substituted';

    public const string ABSENT = 'absent';

    public const string OPEN = 'open';

    public const array LABELS = [
        self::TAUGHT => 'Mengajar', self::SUBSTITUTED => 'Diganti', self::ABSENT => 'Tidak mengajar', self::OPEN => 'Dilepas (belum ada pengganti)',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['session_date' => 'immutable_date', 'released_at' => 'immutable_datetime', 'claimed_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<LessonPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(LessonPeriod::class, 'lesson_period_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function originalTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'original_teacher_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actualTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actual_teacher_id');
    }
}
