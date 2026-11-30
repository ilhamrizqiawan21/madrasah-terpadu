<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportTerm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Deskripsi capaian kompetensi yang ditulis ulang guru untuk satu siswa.
 *
 * @property int $id
 * @property int $teaching_assignment_id
 * @property int $student_id
 * @property ReportTerm $term
 * @property string $description
 * @property int|null $updated_by
 */
#[Fillable(['teaching_assignment_id', 'student_id', 'term', 'description', 'updated_by'])]
class CompetencyOverride extends Model
{
    protected function casts(): array
    {
        return ['term' => ReportTerm::class];
    }
}
