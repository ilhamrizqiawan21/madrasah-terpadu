<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Lingkup materi (sumatif) satu penugasan mengajar; satu LM = satu sheet `SUM n` di RDM.
 *
 * @property int $id
 * @property int $teaching_assignment_id
 * @property int $sequence
 * @property int|null $learning_objective_id
 * @property string $summary
 * @property int $kktp
 * @property bool $include_in_mid
 */
#[Fillable(['teaching_assignment_id', 'sequence', 'learning_objective_id', 'summary', 'kktp', 'include_in_mid'])]
class AssessmentScope extends Model
{
    protected function casts(): array
    {
        return ['sequence' => 'integer', 'kktp' => 'integer', 'include_in_mid' => 'boolean'];
    }

    /**
     * @return BelongsTo<TeachingAssignment, $this>
     */
    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }

    /**
     * @return BelongsTo<LearningObjective, $this>
     */
    public function learningObjective(): BelongsTo
    {
        return $this->belongsTo(LearningObjective::class);
    }

    /**
     * Tugas e-learning yang nilainya mengisi lingkup ini (ADR-081); kosong untuk lingkup manual atau impor.
     *
     * @return HasOne<Assignment, $this>
     */
    public function sourceAssignment(): HasOne
    {
        return $this->hasOne(Assignment::class, 'report_scope_id');
    }

    /**
     * @return HasMany<SummativeScore, $this>
     */
    public function scores(): HasMany
    {
        return $this->hasMany(SummativeScore::class);
    }
}
