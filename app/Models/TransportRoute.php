<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Rute antar-jemput siswa.
 *
 * @property int $id
 * @property int $unit_id
 * @property int|null $vehicle_id
 * @property string $name
 * @property string $pickup_area
 * @property string $departure_time
 * @property string|null $return_time
 * @property int $monthly_fee
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 * @property-read TransportVehicle|null $vehicle
 */
#[Fillable([
    'unit_id',
    'vehicle_id',
    'name',
    'pickup_area',
    'departure_time',
    'return_time',
    'monthly_fee',
    'is_active',
])]
class TransportRoute extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monthly_fee' => 'integer',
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
     * @return BelongsTo<TransportVehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class, 'vehicle_id');
    }

    /**
     * @return HasMany<TransportRouteStudent, $this>
     */
    public function passengers(): HasMany
    {
        return $this->hasMany(TransportRouteStudent::class, 'route_id');
    }
}
