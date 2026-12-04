<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PpdbRequirementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Definisi persyaratan PPDB terstruktur dan berversi per gelombang (ADR-053 / T-2305).
 *
 * @property int $id
 * @property int $ppdb_wave_id
 * @property int $version
 * @property string $key
 * @property string $label
 * @property PpdbRequirementType $type
 * @property bool $is_required
 * @property int $position
 * @property string|null $help_text
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read PpdbWave $wave
 */
#[Fillable(['ppdb_wave_id', 'version', 'key', 'label', 'type', 'is_required', 'position', 'help_text'])]
class PpdbWaveRequirement extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'type' => PpdbRequirementType::class,
            'is_required' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PpdbWave, $this>
     */
    public function wave(): BelongsTo
    {
        return $this->belongsTo(PpdbWave::class, 'ppdb_wave_id');
    }
}
