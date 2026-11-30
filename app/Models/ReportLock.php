<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportTerm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kunci rapor satu rombel untuk satu jenis rapor; selama ada, nilai dan catatan tidak bisa diubah.
 *
 * @property int $id
 * @property int $classroom_id
 * @property ReportTerm $term
 * @property int $locked_by
 * @property Carbon $locked_at
 */
#[Fillable(['classroom_id', 'term', 'locked_by', 'locked_at'])]
class ReportLock extends Model
{
    protected function casts(): array
    {
        return ['term' => ReportTerm::class, 'locked_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }
}
