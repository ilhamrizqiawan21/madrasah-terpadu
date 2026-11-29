<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Jurnal manual (ADR-037). Append-only: koreksi = jurnal pembalik. Hanya ditulis lewat JournalService.
 *
 * @property int $id
 * @property int $unit_id
 * @property CarbonImmutable $entry_date
 * @property string|null $number
 * @property string $description
 * @property int|null $reverses_journal_id
 * @property string|null $reversal_reason
 * @property int $created_by
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, JournalLine> $lines
 * @property-read Journal|null $reversedBy
 */
#[Fillable(['unit_id', 'entry_date', 'number', 'description', 'reverses_journal_id', 'reversal_reason', 'created_by'])]
class Journal extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['entry_date' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * @return HasOne<Journal, $this>
     */
    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_journal_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
