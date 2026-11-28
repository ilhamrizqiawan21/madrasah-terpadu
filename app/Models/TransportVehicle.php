<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Kendaraan antar-jemput siswa per unit.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $code
 * @property string $plate_number
 * @property string $name
 * @property string $driver_name
 * @property string|null $driver_phone
 * @property int $capacity
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 */
#[Fillable([
    'unit_id',
    'code',
    'plate_number',
    'name',
    'driver_name',
    'driver_phone',
    'capacity',
    'is_active',
])]
class TransportVehicle extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return HasMany<TransportRoute, $this>
     */
    public function routes(): HasMany
    {
        return $this->hasMany(TransportRoute::class, 'vehicle_id');
    }
}
