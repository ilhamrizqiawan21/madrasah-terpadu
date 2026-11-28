<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kehadiran siswa per mata pelajaran (Absensi > Absensi per Mapel).
 * Ditulis lewat App\Services\Attendance\SubjectAttendanceService.
 *
 * @property int $id
 * @property int $classroom_id
 * @property int $subject_id
 * @property int|null $lesson_period_id
 * @property int $student_id
 * @property CarbonImmutable $attendance_date
 * @property AttendanceStatus $status
 * @property string|null $notes
 * @property int|null $recorded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Classroom $classroom
 * @property-read Subject $subject
 * @property-read LessonPeriod|null $lessonPeriod
 * @property-read Student $student
 * @property-read User|null $recordedBy
 */
#[Fillable([
    'classroom_id',
    'subject_id',
    'lesson_period_id',
    'student_id',
    'attendance_date',
    'status',
    'notes',
    'recorded_by',
])]
class SubjectAttendance extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attendance_date' => 'immutable_date',
            'status' => AttendanceStatus::class,
        ];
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
    public function lessonPeriod(): BelongsTo
    {
        return $this->belongsTo(LessonPeriod::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
