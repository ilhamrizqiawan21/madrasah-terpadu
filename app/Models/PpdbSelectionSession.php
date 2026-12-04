<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $ppdb_wave_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property bool $is_active
 * @property int|null $capacity
 * @property-read PpdbWave $wave
 */
#[Fillable(['ppdb_wave_id', 'starts_at', 'ends_at', 'is_active', 'capacity'])]
class PpdbSelectionSession extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<PpdbWave, $this> */
    public function wave(): BelongsTo
    {
        return $this->belongsTo(PpdbWave::class, 'ppdb_wave_id');
    }

    /** @return HasMany<PpdbApplicant, $this> */
    public function applicants(): HasMany
    {
        return $this->hasMany(PpdbApplicant::class, 'selection_session_id');
    }
}
