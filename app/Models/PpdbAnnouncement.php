<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pengumuman umum PPDB per gelombang dari panitia (ADR-052 revisi 1, T-2205).
 *
 * @property int $id
 * @property int $ppdb_wave_id
 * @property string $title
 * @property string $body
 * @property CarbonImmutable $published_at
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read PpdbWave $wave
 * @property-read User|null $creator
 */
#[Fillable(['ppdb_wave_id', 'title', 'body', 'published_at', 'created_by'])]
class PpdbAnnouncement extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PpdbWave, $this>
     */
    public function wave(): BelongsTo
    {
        return $this->belongsTo(PpdbWave::class, 'ppdb_wave_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
