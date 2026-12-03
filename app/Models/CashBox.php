<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rekening kas/bank/gateway per unit (ADR-050 butir 3).
 *
 * @property int $id
 * @property int $unit_id
 * @property string $kind cash|bank|gateway
 * @property string $name
 * @property string|null $bank_name
 * @property string|null $account_number
 * @property int|null $ledger_account_id
 * @property bool $is_active
 * @property bool $is_default
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Unit $unit
 * @property-read LedgerAccount|null $ledgerAccount
 */
#[Fillable([
    'unit_id',
    'kind',
    'name',
    'bank_name',
    'account_number',
    'ledger_account_id',
    'is_active',
    'is_default',
])]
class CashBox extends Model
{
    public const string KIND_CASH = 'cash';

    public const string KIND_BANK = 'bank';

    public const string KIND_GATEWAY = 'gateway';

    public const array KINDS = [
        self::KIND_CASH => 'Kas Tunai',
        self::KIND_BANK => 'Rekening Bank',
        self::KIND_GATEWAY => 'Payment Gateway',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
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
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    /**
     * @return HasMany<CashEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(CashEntry::class, 'cash_box_id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
