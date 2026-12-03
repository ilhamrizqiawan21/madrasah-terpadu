<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Pos akun kas (COA) per unit: `in` = pendapatan/sumber dana, `out` = pengeluaran (ADR-030).
 *
 * @property int $id
 * @property int $unit_id
 * @property string|null $code
 * @property string $name
 * @property string $direction in|out
 * @property string|null $ledger_type income|expense|liability|equity
 * @property int|null $ledger_account_id
 * @property string|null $system_key
 * @property bool $is_active
 * @property-read Unit $unit
 * @property-read LedgerAccount|null $ledgerAccount
 */
#[Fillable(['unit_id', 'code', 'name', 'direction', 'ledger_type', 'ledger_account_id', 'system_key', 'is_active'])]
class CashAccount extends Model
{
    public const string IN = 'in';

    public const string OUT = 'out';

    /** @var array<string, string> */
    public const array LEDGER_TYPES = [
        'income' => 'Pendapatan',
        'expense' => 'Beban',
        'liability' => 'Kewajiban / Titipan',
        'equity' => 'Ekuitas / Modal',
    ];

    public const string SYSTEM_BOS_INCOME = 'bos_income';

    public const string SYSTEM_BOS_EXPENSE = 'bos_expense';

    public const string SYSTEM_ZIS_DISTRIBUTION = 'zis_distribution';

    public const string SYSTEM_PAYROLL = 'payroll';

    public const string SYSTEM_WALLET_DEPOSIT = 'wallet_deposit';

    public const string SYSTEM_TRANSFER = 'transfer';

    /** Sumber dana terikat: hanya boleh dibelanjakan lewat menunya sendiri (mis. BOS lewat BKU BOS). */
    public const array RESTRICTED_FUNDING = [self::SYSTEM_BOS_INCOME, 'zis_infaq', 'zis_shodaqoh', 'zis_zakat_mal', 'zis_zakat_fitrah', self::SYSTEM_WALLET_DEPOSIT, self::SYSTEM_TRANSFER];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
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
        return $this->belongsTo(LedgerAccount::class);
    }

    public static function defaultLedgerType(string $direction, ?string $systemKey): string
    {
        if ($systemKey === self::SYSTEM_WALLET_DEPOSIT || ($systemKey !== null && str_starts_with($systemKey, 'zis_'))) {
            return 'liability';
        }

        return $direction === self::IN ? 'income' : 'expense';
    }

    /**
     * Pos pendapatan yang boleh membiayai pos pengeluaran ini (Alokasi Dana). Kosong = semua boleh.
     *
     * @return BelongsToMany<CashAccount, $this>
     */
    public function allowedFundingAccounts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'cash_account_allocations', 'expense_account_id', 'income_account_id')->withTimestamps();
    }

    public function label(): string
    {
        return $this->code !== null && $this->code !== '' ? "{$this->code} · {$this->name}" : $this->name;
    }
}
