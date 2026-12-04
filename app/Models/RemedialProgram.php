<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RemedialComponent;
use App\Enums\RemedialMethod;
use App\Enums\RemedialProgramStatus;
use App\Enums\ReportTerm;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Program remedial per komponen nilai (ADR-051 / T-2101). Ditulis hanya lewat RemedialService.
 *
 * @property int $id
 * @property int $teaching_assignment_id
 * @property ReportTerm $term
 * @property RemedialComponent $component
 * @property int|null $assessment_scope_id
 * @property RemedialMethod $method
 * @property CarbonImmutable|null $scheduled_on
 * @property int|null $exam_id
 * @property string|null $instructions
 * @property RemedialProgramStatus $status
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read TeachingAssignment $teachingAssignment
 * @property-read AssessmentScope|null $assessmentScope
 * @property-read Exam|null $exam
 * @property-read User|null $creator
 * @property-read Collection<int, RemedialParticipant> $participants
 */
#[Fillable([
    'teaching_assignment_id', 'term', 'component', 'assessment_scope_id',
    'method', 'scheduled_on', 'exam_id', 'instructions', 'status', 'created_by',
])]
class RemedialProgram extends Model
{
    public const int MAX_ATTEMPTS = 2;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'term' => ReportTerm::class,
            'component' => RemedialComponent::class,
            'method' => RemedialMethod::class,
            'scheduled_on' => 'immutable_date',
            'status' => RemedialProgramStatus::class,
        ];
    }

    /** @return BelongsTo<TeachingAssignment, $this> */
    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }

    /** @return BelongsTo<AssessmentScope, $this> */
    public function assessmentScope(): BelongsTo
    {
        return $this->belongsTo(AssessmentScope::class);
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<RemedialParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(RemedialParticipant::class)->orderBy('id');
    }
}
