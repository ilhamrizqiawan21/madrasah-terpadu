<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportTerm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tanda guru sudah mengirim nilai satu penugasan untuk satu jenis rapor. Dibuka = baris dihapus (tercatat di audit).
 *
 * @property int $id
 * @property int $teaching_assignment_id
 * @property ReportTerm $term
 * @property int $submitted_by
 * @property Carbon $submitted_at
 */
#[Fillable(['teaching_assignment_id', 'term', 'submitted_by', 'submitted_at'])]
class GradeSubmission extends Model
{
    protected function casts(): array
    {
        return ['term' => ReportTerm::class, 'submitted_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
