<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Aset & inventaris sarana sekolah per unit.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $code
 * @property string $name
 * @property string $category
 * @property string|null $location
 * @property int $quantity
 * @property string $condition
 * @property CarbonImmutable|null $acquired_on
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 */
#[Fillable([
    'unit_id',
    'code',
    'name',
    'category',
    'location',
    'quantity',
    'condition',
    'acquired_on',
    'notes',
])]
class InventoryAsset extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'acquired_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
