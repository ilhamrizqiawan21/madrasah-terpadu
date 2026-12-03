<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tulis pos akun (COA) dan aturan Alokasi Dana (ADR-030). Pos yang sudah dipakai di buku kas
 * tidak bisa dihapus atau dipindah jenis/unitnya; pos sistem tidak bisa dihapus.
 */
final class CashAccountService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LedgerAccountService $ledgerAccounts,
    ) {}

    /**
     * @param  array{unit_id: int, code: string|null, name: string, direction: string, ledger_type?: string|null, is_active: bool}  $data
     */
    public function create(array $data, User $actor): CashAccount
    {
        return DB::transaction(function () use ($data, $actor): CashAccount {
            $data['ledger_type'] ??= CashAccount::defaultLedgerType($data['direction'], null);
            $account = CashAccount::query()->create($data);
            $this->ledgerAccounts->ensureCashAccountLedger($account);
            $this->audit->record('cash_account.created', $account, null, $data, $actor->id);

            return $account;
        });
    }

    /**
     * @param  array{unit_id: int, code: string|null, name: string, direction: string, ledger_type?: string|null, is_active: bool}  $data
     */
    public function update(CashAccount $account, array $data, User $actor): void
    {
        if (($data['direction'] !== $account->direction || $data['unit_id'] !== $account->unit_id) && ($this->isUsed($account) || $account->system_key !== null)) {
            throw ValidationException::withMessages(['direction' => 'Jenis aliran dan unit tidak bisa diubah karena pos ini sudah dipakai di buku kas.']);
        }
        $nextLedgerType = $data['ledger_type'] ?? $account->ledger_type ?? CashAccount::defaultLedgerType($data['direction'], $account->system_key);
        if ($nextLedgerType !== $account->ledger_type && ($this->isUsed($account) || $account->system_key !== null)) {
            throw ValidationException::withMessages(['ledger_type' => 'Jenis akun pembukuan tidak bisa diubah karena pos ini sudah dipakai atau pos sistem.']);
        }

        DB::transaction(function () use ($data, $nextLedgerType, $account, $actor): void {
            $payload = [...$data, 'ledger_type' => $nextLedgerType];
            $before = $account->only(array_keys($payload));
            $account->fill($payload)->save();
            $this->ledgerAccounts->ensureCashAccountLedger($account);
            $this->audit->record('cash_account.updated', $account, $before, $payload, $actor->id);
        });
    }

    public function delete(CashAccount $account, User $actor): void
    {
        if ($account->system_key !== null) {
            throw ValidationException::withMessages(['master' => 'Pos sistem tidak bisa dihapus.']);
        }
        if ($this->isUsed($account)) {
            throw ValidationException::withMessages(['master' => 'Pos ini sudah dipakai di buku kas. Nonaktifkan saja agar riwayat tetap utuh.']);
        }

        DB::transaction(function () use ($account, $actor): void {
            $ledgerAccountId = $account->ledger_account_id;
            $this->audit->record('cash_account.deleted', $account, $account->only(['unit_id', 'name', 'direction']), null, $actor->id);
            $account->delete();

            if ($ledgerAccountId !== null) {
                $ledgerAccount = LedgerAccount::query()->find($ledgerAccountId);
                if (
                    $ledgerAccount instanceof LedgerAccount
                    && $ledgerAccount->system_key === null
                    && ! JournalLine::query()->where('ledger_account_id', $ledgerAccount->id)->exists()
                    && ! CashAccount::query()->where('ledger_account_id', $ledgerAccount->id)->exists()
                ) {
                    $ledgerAccount->delete();
                }
            }
        });
    }

    /**
     * @param  list<int>  $incomeIds
     */
    public function syncAllocation(CashAccount $expense, array $incomeIds, User $actor): void
    {
        DB::transaction(function () use ($expense, $incomeIds, $actor): void {
            $before = $expense->allowedFundingAccounts()->pluck('cash_accounts.id')->all();
            $expense->allowedFundingAccounts()->sync($incomeIds);
            $this->audit->record('cash_allocation.updated', $expense, ['income_ids' => $before], ['income_ids' => $incomeIds], $actor->id);
        });
    }

    private function isUsed(CashAccount $account): bool
    {
        return CashEntry::query()->where('cash_account_id', $account->id)->orWhere('funding_account_id', $account->id)->exists();
    }
}
