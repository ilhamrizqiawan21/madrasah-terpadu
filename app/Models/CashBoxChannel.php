<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aturan pemetaan kanal Midtrans per unit ke rekening kas/bank (ADR-050 butir 3).
 *
 * @property int $id
 * @property int $unit_id
 * @property string $channel
 * @property int $cash_box_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Unit $unit
 * @property-read CashBox $cashBox
 */
#[Fillable([
    'unit_id',
    'channel',
    'cash_box_id',
])]
class CashBoxChannel extends Model
{
    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<CashBox, $this>
     */
    public function cashBox(): BelongsTo
    {
        return $this->belongsTo(CashBox::class);
    }
}
