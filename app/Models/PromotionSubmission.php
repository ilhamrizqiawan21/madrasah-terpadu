<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Status pengajuan keputusan kenaikan satu rombel oleh wali kelas (U-15).
 *
 * @property int $id
 * @property int $classroom_id
 * @property int|null $submitted_by
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $reopened_by
 * @property CarbonImmutable|null $reopened_at
 * @property string|null $reopen_reason
 * @property-read User|null $submitter
 */
#[Fillable(['classroom_id', 'submitted_by', 'submitted_at', 'reopened_by', 'reopened_at', 'reopen_reason'])]
class PromotionSubmission extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['submitted_at' => 'immutable_datetime', 'reopened_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
