<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nilai sumatif satu siswa pada satu lingkup materi. Kosong = belum dinilai (bukan 0).
 *
 * @property int $id
 * @property int $assessment_scope_id
 * @property int $student_id
 * @property string|null $score
 */
#[Fillable(['assessment_scope_id', 'student_id', 'score'])]
class SummativeScore extends Model
{
    protected function casts(): array
    {
        return ['score' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<AssessmentScope, $this>
     */
    public function scope(): BelongsTo
    {
        return $this->belongsTo(AssessmentScope::class, 'assessment_scope_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
