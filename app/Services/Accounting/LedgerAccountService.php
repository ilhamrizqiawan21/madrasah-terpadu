<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\LedgerMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bagan akun pembukuan berpasangan dan pemetaan pos kas → akun (ADR-037).
 */
final class LedgerAccountService
{
    /** @var array<string, array{code: string, name: string, type: string}> */
    public const array DEFAULTS = [
        'kas' => ['code' => '1-100', 'name' => 'Kas Bendahara', 'type' => 'asset'],
        'bank' => ['code' => '1-110', 'name' => 'Bank Rekening Unit', 'type' => 'asset'],
        'wallet' => ['code' => '2-100', 'name' => 'Titipan Saldo Kantin', 'type' => 'liability'],
        'zis' => ['code' => '2-200', 'name' => 'Dana ZIS (Titipan)', 'type' => 'liability'],
        'equity' => ['code' => '3-100', 'name' => 'Ekuitas & Saldo Awal', 'type' => 'equity'],
        'fees' => ['code' => '4-100', 'name' => 'Pendapatan Tagihan Sekolah', 'type' => 'income'],
        'bos_income' => ['code' => '4-300', 'name' => 'Pendapatan Dana BOS', 'type' => 'income'],
        'income_other' => ['code' => '4-900', 'name' => 'Pendapatan Lain-lain', 'type' => 'income'],
        'payroll' => ['code' => '5-200', 'name' => 'Beban Gaji & Honor', 'type' => 'expense'],
        'bos_expense' => ['code' => '5-300', 'name' => 'Beban Kegiatan BOS', 'type' => 'expense'],
        'expense_other' => ['code' => '5-900', 'name' => 'Beban Lain-lain', 'type' => 'expense'],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Akun bawaan dibuat sekali per unit dan dipakai ulang.
     *
     * @return array<string, int> system_key => ledger_account_id
     */
    public function ensureDefaults(int $unitId): array
    {
        if (! Unit::query()->whereKey($unitId)->exists()) {
            return [];
        }

        $existing = LedgerAccount::query()->where('unit_id', $unitId)->whereNotNull('system_key')->pluck('id', 'system_key')->all();

        foreach (self::DEFAULTS as $key => $def) {
            if (isset($existing[$key])) {
                continue;
            }
            $code = $def['code'];
            while (LedgerAccount::query()->where('unit_id', $unitId)->where('code', $code)->exists()) {
                $code .= 'x';
            }
            $existing[$key] = LedgerAccount::query()->create([
                'unit_id' => $unitId, 'code' => $code, 'name' => $def['name'], 'type' => $def['type'], 'system_key' => $key, 'is_active' => true,
            ])->id;
        }

        return array_map(intval(...), $existing);
    }

    /**
     * Akun bawaan sebuah pos kas bila belum dipetakan.
     */
    public static function defaultKeyFor(string $direction, ?string $systemKey): string
    {
        return match (true) {
            $systemKey === CashAccount::SYSTEM_WALLET_DEPOSIT => 'wallet',
            $systemKey !== null && str_starts_with($systemKey, 'zis_') => 'zis',
            $systemKey === CashAccount::SYSTEM_BOS_INCOME => 'bos_income',
            $systemKey === CashAccount::SYSTEM_BOS_EXPENSE => 'bos_expense',
            $systemKey === CashAccount::SYSTEM_PAYROLL => 'payroll',
            $systemKey === 'ppdb_fee', $systemKey !== null && str_starts_with($systemKey, 'fee_') => 'fees',
            $direction === CashAccount::IN => 'income_other',
            default => 'expense_other',
        };
    }

    /**
     * @param  array{unit_id: int, code: string, name: string, type: string, is_active: bool}  $data
     */
    public function create(array $data, User $actor): LedgerAccount
    {
        return DB::transaction(function () use ($data, $actor): LedgerAccount {
            $account = LedgerAccount::query()->create($data);
            $this->audit->record('ledger_account.created', $account, null, $data, $actor->id);

            return $account;
        });
    }

    /**
     * @param  array{code: string, name: string, type: string, is_active: bool}  $data
     */
    public function update(LedgerAccount $account, array $data, User $actor): void
    {
        if ($data['type'] !== $account->type && ($account->system_key !== null || $this->isUsed($account))) {
            throw ValidationException::withMessages(['type' => 'Jenis akun tidak bisa diubah karena akun ini sudah dipakai atau akun bawaan.']);
        }
        if ($account->system_key !== null && $data['is_active'] === false) {
            throw ValidationException::withMessages(['is_active' => 'Akun bawaan tidak bisa dinonaktifkan.']);
        }

        DB::transaction(function () use ($account, $data, $actor): void {
            $before = $account->only(array_keys($data));
            $account->fill($data)->save();
            $this->audit->record('ledger_account.updated', $account, $before, $data, $actor->id);
        });
    }

    public function delete(LedgerAccount $account, User $actor): void
    {
        if ($account->system_key !== null) {
            throw ValidationException::withMessages(['master' => 'Akun bawaan tidak bisa dihapus.']);
        }
        if ($this->isUsed($account)) {
            throw ValidationException::withMessages(['master' => 'Akun ini sudah dipakai di jurnal atau pemetaan. Nonaktifkan saja agar riwayat tetap utuh.']);
        }

        DB::transaction(function () use ($account, $actor): void {
            $this->audit->record('ledger_account.deleted', $account, $account->only(['code', 'name', 'type']), null, $actor->id);
            $account->delete();
        });
    }

    /** Pilih akun untuk pos kas; null mengembalikan ke akun bawaan. */
    public function map(CashAccount $cashAccount, ?LedgerAccount $target, User $actor): void
    {
        if ($target instanceof LedgerAccount && ($target->unit_id !== $cashAccount->unit_id || ! $target->is_active)) {
            throw ValidationException::withMessages(['ledger_account_id' => 'Akun harus aktif dan satu unit dengan pos kas.']);
        }
        if ($target instanceof LedgerAccount && in_array($target->system_key, ['kas', 'bank'], true)) {
            throw ValidationException::withMessages(['ledger_account_id' => 'Akun Kas dan Bank dipakai otomatis sebagai lawan transaksi, tidak bisa dipilih sebagai pemetaan.']);
        }

        DB::transaction(function () use ($cashAccount, $target, $actor): void {
            if ($target === null) {
                LedgerMapping::query()->where('cash_account_id', $cashAccount->id)->delete();
            } else {
                LedgerMapping::query()->updateOrCreate(
                    ['cash_account_id' => $cashAccount->id],
                    ['unit_id' => $cashAccount->unit_id, 'ledger_account_id' => $target->id],
                );
            }
            $this->audit->record('ledger_mapping.updated', $cashAccount, null, ['ledger_account_id' => $target?->id], $actor->id);
        });
    }

    private function isUsed(LedgerAccount $account): bool
    {
        return JournalLine::query()->where('ledger_account_id', $account->id)->exists()
            || LedgerMapping::query()->where('ledger_account_id', $account->id)->exists();
    }
}
