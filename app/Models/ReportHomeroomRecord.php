<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportTerm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ketidakhadiran (sakit/izin/alpa) dan catatan wali kelas di rapor satu siswa.
 *
 * @property int $id
 * @property int $classroom_id
 * @property int $student_id
 * @property ReportTerm $term
 * @property int $sick
 * @property int $permit
 * @property int $absent
 * @property string|null $note
 * @property int|null $updated_by
 */
#[Fillable(['classroom_id', 'student_id', 'term', 'sick', 'permit', 'absent', 'note', 'updated_by'])]
class ReportHomeroomRecord extends Model
{
    protected function casts(): array
    {
        return ['term' => ReportTerm::class, 'sick' => 'integer', 'permit' => 'integer', 'absent' => 'integer'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
