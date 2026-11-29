<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Periode keputusan kenaikan kelas yang dibuka admin untuk satu tahun ajaran (U-15).
 *
 * @property int $id
 * @property int $academic_year_id
 * @property int $opened_by
 * @property CarbonImmutable $opened_at
 */
#[Fillable(['academic_year_id', 'opened_by', 'opened_at'])]
class PromotionRound extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['opened_at' => 'immutable_datetime'];
    }
}
