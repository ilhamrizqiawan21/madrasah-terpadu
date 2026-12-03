<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\BosActivity;
use App\Models\BosExpense;
use App\Models\BosTranche;
use App\Models\CashAccount;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dana BOS (ADR-030 §5): termin masuk → RKAS (pagu per kegiatan, total ≤ dana termin) → belanja
 * (realisasi ≤ pagu). Uang selalu lewat CashLedgerService sehingga BKU BOS dan Buku Kas Umum sama.
 * Pos sistem `bos_income` hanya boleh dibelanjakan dari menu ini (lihat CashAccount::RESTRICTED_FUNDING).
 */
final class BosService
{
    public const string SOURCE_TRANCHE = 'bos_tranche';

    public const string SOURCE_EXPENSE = 'bos_expense';

    public function __construct(
        private readonly CashLedgerService $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function incomeAccount(int $unitId): CashAccount
    {
        return $this->ledger->systemAccount($unitId, CashAccount::SYSTEM_BOS_INCOME, 'Dana BOS', CashAccount::IN);
    }

    public function expenseAccount(int $unitId): CashAccount
    {
        return $this->ledger->systemAccount($unitId, CashAccount::SYSTEM_BOS_EXPENSE, 'Belanja BOS', CashAccount::OUT);
    }

    /**
     * @param  array{unit_id: int, fiscal_year: int, fund_type?: string, name: string, received_date: string, amount: int, cash_box_id: int, reference_no?: string|null, notes?: string|null}  $data
     */
    public function receiveTranche(array $data, User $actor): BosTranche
    {
        return DB::transaction(function () use ($data, $actor): BosTranche {
            $name = trim($data['name']);
            $entry = $this->ledger->record([
                'unit_id' => $data['unit_id'], 'entry_date' => $data['received_date'],
                'cash_account_id' => $this->incomeAccount($data['unit_id'])->id,
                'amount' => $data['amount'], 'cash_box_id' => $data['cash_box_id'],
                'reference_no' => $data['reference_no'] ?? null, 'counterparty' => 'Dana BOS',
                'description' => mb_substr('Pencairan '.(BosTranche::FUND_TYPES[$data['fund_type'] ?? 'reguler'] ?? 'Dana BOS')." {$name} {$data['fiscal_year']}", 0, 255),
                'source_type' => self::SOURCE_TRANCHE,
            ], $actor);

            $tranche = BosTranche::query()->create([
                'unit_id' => $data['unit_id'], 'fiscal_year' => $data['fiscal_year'], 'fund_type' => $data['fund_type'] ?? 'reguler', 'name' => $name,
                'received_date' => $entry->entry_date->toDateString(), 'amount' => $entry->amount, 'cash_box' => $entry->cash_box,
                'reference_no' => $entry->reference_no, 'notes' => self::clean($data['notes'] ?? null),
                'cash_entry_id' => $entry->id, 'recorded_by' => $actor->id,
            ]);
            $this->audit->record('bos_tranche.received', $tranche, null, ['amount' => $tranche->amount, 'name' => $tranche->label()], $actor->id);

            return $tranche;
        });
    }

    /** Termin hanya bisa dibatalkan selama belum punya kegiatan RKAS. */
    public function cancelTranche(BosTranche $tranche, string $reason, User $actor): void
    {
        DB::transaction(function () use ($tranche, $reason, $actor): void {
            $locked = BosTranche::query()->whereKey($tranche->id)->lockForUpdate()->firstOrFail();
            if ($locked->cancelled_at !== null) {
                throw ValidationException::withMessages(['reason' => 'Termin ini sudah dibatalkan.']);
            }
            if ($locked->activities()->exists()) {
                throw ValidationException::withMessages(['reason' => 'Hapus dulu kegiatan RKAS termin ini sebelum membatalkannya.']);
            }

            $this->ledger->reverse($locked->cashEntry(), $reason, $actor);
            $locked->update(['cancelled_at' => now(), 'cancel_reason' => mb_substr(trim($reason), 0, 255)]);
            $this->audit->record('bos_tranche.cancelled', $locked, null, ['reason' => $reason], $actor->id);
        });
    }

    /**
     * @param  array{code?: string|null, name: string, budget: int, notes?: string|null}  $data
     */
    public function saveActivity(BosTranche $tranche, array $data, User $actor, ?BosActivity $activity = null): BosActivity
    {
        return DB::transaction(function () use ($tranche, $data, $actor, $activity): BosActivity {
            $locked = BosTranche::query()->whereKey($tranche->id)->lockForUpdate()->firstOrFail();
            if ($locked->cancelled_at !== null) {
                throw ValidationException::withMessages(['budget' => 'Termin ini sudah dibatalkan.']);
            }

            $others = (int) $locked->activities()->when($activity !== null, fn ($q) => $q->whereKeyNot($activity?->id))->sum('budget');
            $room = $locked->amount - $others;
            if ($data['budget'] > $room) {
                throw ValidationException::withMessages([
                    'budget' => 'Total pagu melebihi dana termin. Sisa yang bisa dianggarkan '.Money::format(max(0, $room)).'.',
                ]);
            }
            if ($activity !== null) {
                $spent = $this->spent($activity->id);
                if ($data['budget'] < $spent) {
                    throw ValidationException::withMessages(['budget' => 'Pagu tidak boleh di bawah realisasi '.Money::format($spent).'.']);
                }
            }

            $name = trim($data['name']);
            $duplicate = $locked->activities()->where('name', $name)->when($activity !== null, fn ($q) => $q->whereKeyNot($activity?->id))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['name' => 'Kegiatan dengan nama ini sudah ada di termin yang sama.']);
            }

            $attrs = ['code' => self::clean($data['code'] ?? null), 'name' => $name, 'budget' => $data['budget'], 'notes' => self::clean($data['notes'] ?? null)];
            $before = $activity?->only(['code', 'name', 'budget']);
            if ($activity === null) {
                $activity = $locked->activities()->create($attrs);
            } else {
                $activity->update($attrs);
            }
            $this->audit->record('bos_activity.saved', $activity, $before, $activity->only(['code', 'name', 'budget']), $actor->id);

            return $activity;
        });
    }

    public function deleteActivity(BosActivity $activity, User $actor): void
    {
        DB::transaction(function () use ($activity, $actor): void {
            BosTranche::query()->whereKey($activity->bos_tranche_id)->lockForUpdate()->first();
            if ($activity->expenses()->exists()) {
                throw ValidationException::withMessages(['activity' => 'Kegiatan yang sudah punya belanja tidak bisa dihapus. Turunkan pagunya bila perlu.']);
            }
            $this->audit->record('bos_activity.deleted', $activity, $activity->only(['code', 'name', 'budget']), null, $actor->id);
            $activity->delete();
        });
    }

    /**
     * @param  array{spent_date: string, amount: int, cash_box_id: int, reference_no?: string|null, vendor?: string|null, description: string}  $data
     */
    public function recordExpense(BosActivity $activity, array $data, User $actor): BosExpense
    {
        return DB::transaction(function () use ($activity, $data, $actor): BosExpense {
            $locked = BosActivity::query()->with('tranche')->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            $tranche = $locked->tranche;
            if ($tranche->cancelled_at !== null) {
                throw ValidationException::withMessages(['bos_activity_id' => 'Termin kegiatan ini sudah dibatalkan.']);
            }
            if ($data['spent_date'] < $tranche->received_date->toDateString()) {
                throw ValidationException::withMessages(['spent_date' => 'Tanggal belanja tidak boleh sebelum dana termin diterima ('.$tranche->received_date->format('d/m/Y').').']);
            }
            $left = $locked->budget - $this->spent($locked->id);
            if ($data['amount'] > $left) {
                throw ValidationException::withMessages(['amount' => 'Melebihi sisa pagu kegiatan '.Money::format(max(0, $left)).'.']);
            }

            $description = trim($data['description']);
            $entry = $this->ledger->record([
                'unit_id' => $tranche->unit_id, 'entry_date' => $data['spent_date'],
                'cash_account_id' => $this->expenseAccount($tranche->unit_id)->id,
                'funding_account_id' => $this->incomeAccount($tranche->unit_id)->id,
                'amount' => $data['amount'], 'cash_box_id' => $data['cash_box_id'],
                'reference_no' => $data['reference_no'] ?? null, 'counterparty' => $data['vendor'] ?? null,
                'description' => mb_substr("{$locked->label()}: {$description}", 0, 255),
                'source_type' => self::SOURCE_EXPENSE,
            ], $actor);

            $expense = $locked->expenses()->create([
                'spent_date' => $entry->entry_date->toDateString(), 'amount' => $entry->amount, 'cash_box' => $entry->cash_box,
                'reference_no' => $entry->reference_no, 'vendor' => $entry->counterparty, 'description' => mb_substr($description, 0, 255),
                'cash_entry_id' => $entry->id, 'recorded_by' => $actor->id,
            ]);
            $this->audit->record('bos_expense.recorded', $expense, null, ['amount' => $expense->amount, 'activity' => $locked->name], $actor->id);

            return $expense;
        });
    }

    public function cancelExpense(BosExpense $expense, string $reason, User $actor): void
    {
        DB::transaction(function () use ($expense, $reason, $actor): void {
            BosActivity::query()->whereKey($expense->bos_activity_id)->lockForUpdate()->first();
            $locked = BosExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ($locked->cancelled_at !== null) {
                throw ValidationException::withMessages(['reason' => 'Belanja ini sudah dibatalkan.']);
            }

            $this->ledger->reverse($locked->cashEntry(), $reason, $actor);
            $locked->update(['cancelled_at' => now(), 'cancel_reason' => mb_substr(trim($reason), 0, 255)]);
            $this->audit->record('bos_expense.cancelled', $locked, null, ['reason' => $reason], $actor->id);
        });
    }

    /** Realisasi satu kegiatan (belanja yang tidak dibatalkan). */
    public function spent(int $activityId): int
    {
        return (int) BosExpense::query()->where('bos_activity_id', $activityId)->whereNull('cancelled_at')->sum('amount');
    }

    private static function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
