<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kartu RFID presensi pegawai (T-2438, ADR-071).
 *
 * Scan dicocokkan lewat `token_hash` SHA-256 (64 hex) dari UID RFID yang dinormalisasi.
 * Maksimal satu kartu aktif per UID dijaga lewat kolom virtual `active_token_hash`.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $issued_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $user
 * @property-read User|null $issuer
 */
#[Fillable(['user_id', 'token_hash', 'issued_at', 'revoked_at', 'issued_by'])]
#[Hidden(['token_hash', 'active_token_hash'])]
class StaffCard extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @param  Builder<StaffCard>  $query
     * @return Builder<StaffCard>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }
}
