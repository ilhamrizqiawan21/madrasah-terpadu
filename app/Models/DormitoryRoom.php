<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Gender;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Kamar asrama per unit (T-1606). Ditulis lewat App\Services\Dormitory\DormitoryService.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $name
 * @property string|null $building
 * @property Gender $gender
 * @property int $capacity
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Unit $unit
 * @property-read Collection<int, DormitoryPlacement> $placements
 * @property-read Collection<int, DormitoryPlacement> $activePlacements
 */
#[Fillable(['unit_id', 'name', 'building', 'gender', 'capacity', 'is_active'])]
class DormitoryRoom extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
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
     * @return HasMany<DormitoryPlacement, $this>
     */
    public function placements(): HasMany
    {
        return $this->hasMany(DormitoryPlacement::class);
    }

    /**
     * @return HasMany<DormitoryPlacement, $this>
     */
    public function activePlacements(): HasMany
    {
        return $this->hasMany(DormitoryPlacement::class)->whereNull('left_on');
    }
}
