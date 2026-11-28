<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\CashEntry;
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
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{unit_id: int, code: string|null, name: string, direction: string, is_active: bool}  $data
     */
    public function create(array $data, User $actor): CashAccount
    {
        return DB::transaction(function () use ($data, $actor): CashAccount {
            $account = CashAccount::query()->create($data);
            $this->audit->record('cash_account.created', $account, null, $data, $actor->id);

            return $account;
        });
    }

    /**
     * @param  array{unit_id: int, code: string|null, name: string, direction: string, is_active: bool}  $data
     */
    public function update(CashAccount $account, array $data, User $actor): void
    {
        if (($data['direction'] !== $account->direction || $data['unit_id'] !== $account->unit_id) && ($this->isUsed($account) || $account->system_key !== null)) {
            throw ValidationException::withMessages(['direction' => 'Jenis aliran dan unit tidak bisa diubah karena pos ini sudah dipakai di buku kas.']);
        }

        DB::transaction(function () use ($data, $account, $actor): void {
            $before = $account->only(array_keys($data));
            $account->fill($data)->save();
            $this->audit->record('cash_account.updated', $account, $before, $data, $actor->id);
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
            $this->audit->record('cash_account.deleted', $account, $account->only(['unit_id', 'name', 'direction']), null, $actor->id);
            $account->delete();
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
