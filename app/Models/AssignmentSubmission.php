<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jawaban siswa untuk satu Tugas & PR beserta nilai guru. Ditulis hanya lewat
 * App\Services\Elearning\AssignmentSubmissionService.
 *
 * @property int $id
 * @property int $assignment_id
 * @property int $student_id
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $note
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $submitted_by
 * @property int|null $late_behavior_record_id
 * @property int|null $score
 * @property string|null $feedback
 * @property CarbonImmutable|null $graded_at
 * @property int|null $graded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Assignment $assignment
 * @property-read Student $student
 */
#[Fillable(['assignment_id', 'student_id', 'file_path', 'file_name', 'note', 'submitted_at', 'submitted_by', 'score', 'feedback', 'graded_at', 'graded_by'])]
class AssignmentSubmission extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'graded_at' => 'immutable_datetime',
            'score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function isLate(): bool
    {
        return $this->submitted_at !== null && $this->submitted_at->greaterThan($this->assignment->due_at);
    }
}
