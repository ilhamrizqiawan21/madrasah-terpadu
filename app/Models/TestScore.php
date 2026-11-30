<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportTerm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nilai tes STS (`mid`) atau SAS/SAT (`final`) satu siswa pada satu penugasan.
 *
 * @property int $id
 * @property int $teaching_assignment_id
 * @property int $student_id
 * @property ReportTerm $term
 * @property string|null $score
 */
#[Fillable(['teaching_assignment_id', 'student_id', 'term', 'score'])]
class TestScore extends Model
{
    protected function casts(): array
    {
        return ['term' => ReportTerm::class, 'score' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
