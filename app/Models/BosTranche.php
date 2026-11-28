<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu pencairan Dana BOS (termin/tahap). Uangnya tercatat sebagai entri masuk di Buku Kas Umum (ADR-030 §5).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $fiscal_year
 * @property string $fund_type
 * @property string $name
 * @property CarbonImmutable $received_date
 * @property int $amount
 * @property string $cash_box
 * @property string|null $reference_no
 * @property string|null $notes
 * @property int $cash_entry_id
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int $recorded_by
 * @property-read Unit $unit
 * @property-read Collection<int, BosActivity> $activities
 */
#[Fillable([
    'unit_id', 'fiscal_year', 'fund_type', 'name', 'received_date', 'amount', 'cash_box', 'reference_no', 'notes',
    'cash_entry_id', 'cancelled_at', 'cancel_reason', 'recorded_by',
])]
class BosTranche extends Model
{
    public const array FUND_TYPES = ['reguler' => 'BOS Reguler', 'kinerja' => 'BOS Kinerja', 'afirmasi' => 'BOS Afirmasi', 'bpopp' => 'BPOPP (BOS Provinsi / Daerah)'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['received_date' => 'immutable_date', 'cancelled_at' => 'immutable_datetime', 'amount' => 'integer', 'fiscal_year' => 'integer'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return HasMany<BosActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(BosActivity::class);
    }

    public function cashEntry(): CashEntry
    {
        return CashEntry::query()->findOrFail($this->cash_entry_id);
    }

    public function label(): string
    {
        $type = $this->fund_type === 'reguler' ? '' : ' ('.(self::FUND_TYPES[$this->fund_type] ?? $this->fund_type).')';

        return "{$this->name} {$this->fiscal_year}{$type}";
    }
}
