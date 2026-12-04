<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExamStatus;
use App\Enums\Permission;
use App\Enums\Role;
use Carbon\CarbonImmutable;
use Database\Factories\ExamFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Ujian CBT (T-1503, ADR-020).
 *
 * @property int $id
 * @property int|null $exam_period_id
 * @property int $subject_id
 * @property string $title
 * @property string|null $grade
 * @property list<int> $classroom_ids
 * @property list<int>|null $student_ids
 * @property CarbonImmutable $opens_at
 * @property CarbonImmutable $closes_at
 * @property int $duration_minutes
 * @property bool $shuffle_questions
 * @property bool $shuffle_options
 * @property array{mcq: int, matching: int, essay_paper: int} $weights
 * @property string|null $access_token
 * @property int $violation_limit
 * @property list<string> $device_modes
 * @property bool $show_result_to_guardian
 * @property ExamStatus $status
 * @property CarbonImmutable|null $locked_at
 * @property int $created_by
 * @property int|null $teacher_id
 */
class Exam extends Model
{
    /** @use HasFactory<ExamFactory> */
    use HasFactory;

    protected $fillable = [
        'exam_period_id',
        'report_term',
        'subject_id',
        'title',
        'grade',
        'classroom_ids',
        'student_ids',
        'opens_at',
        'closes_at',
        'duration_minutes',
        'shuffle_questions',
        'shuffle_options',
        'weights',
        'access_token',
        'violation_limit',
        'device_modes',
        'show_result_to_guardian',
        'status',
        'locked_at',
        'created_by',
        'teacher_id',
    ];

    protected function casts(): array
    {
        return [
            'classroom_ids' => 'array',
            'student_ids' => 'array',
            'opens_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'duration_minutes' => 'integer',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'weights' => 'array',
            'violation_limit' => 'integer',
            'device_modes' => 'array',
            'show_result_to_guardian' => 'boolean',
            'status' => ExamStatus::class,
            'locked_at' => 'immutable_datetime',
        ];
    }

    public function allowsStudent(int $studentId, ?int $classroomId): bool
    {
        if (is_array($this->student_ids) && $this->student_ids !== []) {
            return in_array($studentId, array_map('intval', $this->student_ids), true);
        }

        return $classroomId !== null && in_array($classroomId, array_map('intval', $this->classroom_ids ?? []), true);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<ExamQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(ExamQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ExamSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(ExamSession::class);
    }

    /**
     * @return HasManyThrough<ExamResult, ExamSession, $this>
     */
    public function results(): HasManyThrough
    {
        return $this->hasManyThrough(ExamResult::class, ExamSession::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null
            || $this->status === ExamStatus::Running
            || $this->status === ExamStatus::Finished;
    }

    /**
     * Guru tanpa izin kelola hanya melihat ujian yang dibuatnya atau untuk mapel yang ditugaskan kepadanya.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can(Permission::CbtManage->value) || $user->hasRole(Role::UnitHead->value)) {
            return $query;
        }

        // Guru hanya melihat ujian buatannya atau yang ditetapkan admin kepadanya (guru pengampu).
        return $query->where(fn (Builder $inner) => $inner->where('created_by', $user->id)->orWhere('teacher_id', $user->id));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->created_by === $user->id || $this->teacher_id === $user->id;
    }
}
