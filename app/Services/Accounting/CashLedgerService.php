<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya penulis Buku Kas Umum (ADR-030). Entri tidak pernah diubah atau dihapus;
 * koreksi dibuat sebagai entri pembalik. Pengeluaran wajib punya sumber dana yang diizinkan
 * Alokasi Dana dan saldonya cukup; kunci baris pos sumber dana menjaga dua transaksi bersamaan.
 */
final class CashLedgerService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LedgerAccountService $ledgerAccounts,
        private readonly ManualJournalCashService $manualCash,
    ) {}

    /**
     * @param  array{unit_id: int, entry_date: string, cash_account_id: int, amount: int, cash_box_id: int, funding_account_id?: int|null, reference_no?: string|null, counterparty?: string|null, description: string, source_type?: string|null, source_id?: int|null}  $data
     */
    public function record(array $data, ?User $actor): CashEntry
    {
        if ($data['amount'] <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal harus lebih dari nol.']);
        }
        $date = CarbonImmutable::parse($data['entry_date'], AppTimezone::name())->startOfDay();
        if ($date->greaterThan(CarbonImmutable::now(AppTimezone::name())->startOfDay())) {
            throw ValidationException::withMessages(['entry_date' => 'Tanggal transaksi tidak boleh di masa depan.']);
        }

        return DB::transaction(function () use ($data, $date, $actor): CashEntry {
            $account = CashAccount::query()->whereKey($data['cash_account_id'])->lockForUpdate()->first();
            if (! $account instanceof CashAccount || $account->unit_id !== $data['unit_id'] || ! $account->is_active) {
                throw ValidationException::withMessages(['cash_account_id' => 'Pos akun tidak ditemukan, nonaktif, atau milik unit lain.']);
            }

            $cashBoxId = $data['cash_box_id'];
            $cashBox = $cashBoxId > 0 ? CashBox::query()->whereKey($cashBoxId)->first() : null;
            if (! $cashBox instanceof CashBox || $cashBox->unit_id !== $data['unit_id'] || ! $cashBox->is_active) {
                throw ValidationException::withMessages(['cash_box_id' => 'Rekening tidak aktif atau bukan milik unit ini.']);
            }

            if ($account->direction === CashAccount::IN) {
                $funding = $account;
            } else {
                $funding = $this->lockFunding($account, (int) ($data['funding_account_id'] ?? 0));
                $available = $this->fundingBalance($funding->id);
                if ($data['amount'] > $available) {
                    throw ValidationException::withMessages([
                        'amount' => "Saldo sumber dana {$funding->name} tinggal ".Money::format($available).'.',
                    ]);
                }
            }

            $entry = CashEntry::query()->create([
                'unit_id' => $account->unit_id,
                'entry_date' => $date->toDateString(),
                'cash_account_id' => $account->id,
                'direction' => $account->direction,
                'amount' => $data['amount'],
                'cash_box' => $cashBox->kind === CashBox::KIND_CASH ? 'cash' : 'bank',
                'cash_box_id' => $cashBox->id,
                'funding_account_id' => $funding->id,
                'reference_no' => self::clean($data['reference_no'] ?? null),
                'counterparty' => self::clean($data['counterparty'] ?? null),
                'description' => trim($data['description']),
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'recorded_by' => $actor?->id,
                'created_at' => now(),
            ]);

            $this->audit->record('cash_entry.recorded', $entry, null, [
                'direction' => $entry->direction, 'amount' => $entry->amount, 'account' => $account->name, 'funding' => $funding->name,
            ], $actor?->id);

            return $entry;
        });
    }

    /**
     * Mutasi saldo antar rekening dalam unit yang sama: dua entri berpasangan (`source_type = transfer`)
     * dalam satu transaksi dengan kunci baris pada kedua rekening. Saldo asal tidak boleh minus.
     *
     * @return array{out: CashEntry, in: CashEntry}
     */
    public function transfer(
        CashBox $from,
        CashBox $to,
        int $amount,
        string $date,
        string $note,
        ?User $actor,
        ?string $referenceNo = null,
    ): array {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal harus lebih dari nol.']);
        }
        $parsedDate = CarbonImmutable::parse($date, AppTimezone::name())->startOfDay();
        if ($parsedDate->greaterThan(CarbonImmutable::now(AppTimezone::name())->startOfDay())) {
            throw ValidationException::withMessages(['entry_date' => 'Tanggal transaksi tidak boleh di masa depan.']);
        }
        $cleanNote = trim($note);
        if ($cleanNote === '') {
            throw ValidationException::withMessages(['note' => 'Uraian mutasi wajib diisi.']);
        }
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_cash_box_id' => 'Rekening tujuan harus berbeda dari rekening asal.']);
        }
        if ($from->unit_id !== $to->unit_id) {
            throw ValidationException::withMessages(['to_cash_box_id' => 'Mutasi hanya dapat dilakukan antar rekening dalam unit yang sama.']);
        }

        return DB::transaction(function () use ($from, $to, $amount, $parsedDate, $cleanNote, $actor, $referenceNo): array {
            $ids = [$from->id, $to->id];
            sort($ids);
            $lockedBoxes = CashBox::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $lockedFrom = $lockedBoxes->get($from->id);
            $lockedTo = $lockedBoxes->get($to->id);
            if (! $lockedFrom instanceof CashBox || ! $lockedFrom->is_active) {
                throw ValidationException::withMessages(['from_cash_box_id' => 'Rekening asal tidak ditemukan atau nonaktif.']);
            }
            if (! $lockedTo instanceof CashBox || ! $lockedTo->is_active || $lockedTo->unit_id !== $lockedFrom->unit_id) {
                throw ValidationException::withMessages(['to_cash_box_id' => 'Rekening tujuan tidak ditemukan, nonaktif, atau milik unit lain.']);
            }

            $available = $this->cashBoxBalance($lockedFrom->id);
            if ($amount > $available) {
                throw ValidationException::withMessages([
                    'amount' => "Saldo rekening {$lockedFrom->name} tinggal ".Money::format($available).'.',
                ]);
            }

            $transferAccount = $this->systemAccount($lockedFrom->unit_id, CashAccount::SYSTEM_TRANSFER, 'Mutasi Antar Rekening', CashAccount::OUT);
            $ref = self::clean($referenceNo);
            $now = now();

            $outEntry = CashEntry::query()->create([
                'unit_id' => $lockedFrom->unit_id,
                'entry_date' => $parsedDate->toDateString(),
                'cash_account_id' => $transferAccount->id,
                'direction' => CashAccount::OUT,
                'amount' => $amount,
                'cash_box' => $lockedFrom->kind === CashBox::KIND_CASH ? 'cash' : 'bank',
                'cash_box_id' => $lockedFrom->id,
                'funding_account_id' => $transferAccount->id,
                'reference_no' => $ref,
                'counterparty' => $lockedTo->name,
                'description' => mb_substr("Mutasi ke {$lockedTo->name}: {$cleanNote}", 0, 255),
                'source_type' => 'transfer',
                'source_id' => null,
                'recorded_by' => $actor?->id,
                'created_at' => $now,
            ]);

            $inEntry = CashEntry::query()->create([
                'unit_id' => $lockedTo->unit_id,
                'entry_date' => $parsedDate->toDateString(),
                'cash_account_id' => $transferAccount->id,
                'direction' => CashAccount::IN,
                'amount' => $amount,
                'cash_box' => $lockedTo->kind === CashBox::KIND_CASH ? 'cash' : 'bank',
                'cash_box_id' => $lockedTo->id,
                'funding_account_id' => $transferAccount->id,
                'reference_no' => $ref,
                'counterparty' => $lockedFrom->name,
                'description' => mb_substr("Mutasi dari {$lockedFrom->name}: {$cleanNote}", 0, 255),
                'source_type' => 'transfer',
                'source_id' => $outEntry->id,
                'recorded_by' => $actor?->id,
                'created_at' => $now,
            ]);

            $this->audit->record('cash_entry.transferred', $outEntry, null, [
                'unit_id' => $lockedFrom->unit_id,
                'from_cash_box_id' => $lockedFrom->id,
                'to_cash_box_id' => $lockedTo->id,
                'amount' => $amount,
                'in_entry_id' => $inEntry->id,
            ], $actor?->id);

            return ['out' => $outEntry, 'in' => $inEntry];
        });
    }

    /**
     * Membatalkan entri dengan entri pembalik bertanggal hari ini. Pemasukan yang dananya sudah
     * dibelanjakan tidak bisa dibatalkan (saldo sumber dana tidak boleh minus).
     */
    public function reverse(CashEntry $entry, string $reason, ?User $actor, bool $allowNegative = false): CashEntry
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan koreksi wajib diisi.']);
        }

        return DB::transaction(function () use ($entry, $reason, $actor, $allowNegative): CashEntry {
            $locked = CashEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($locked->reverses_entry_id !== null) {
                throw ValidationException::withMessages(['reason' => 'Entri koreksi tidak bisa dikoreksi lagi.']);
            }
            if (CashEntry::query()->where('reverses_entry_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['reason' => 'Entri ini sudah dikoreksi sebelumnya.']);
            }

            if ($locked->source_type === 'transfer') {
                return $this->reverseTransferPair($locked, $reason, $actor, $allowNegative);
            }

            CashAccount::query()->whereKey($locked->funding_account_id)->lockForUpdate()->first();
            if ($locked->direction === CashAccount::IN && ! $allowNegative) {
                $available = $this->fundingBalance($locked->funding_account_id);
                if ($locked->amount > $available) {
                    throw ValidationException::withMessages([
                        'reason' => 'Dana dari pemasukan ini sudah terpakai. Sisa sumber dana '.Money::format($available).'.',
                    ]);
                }
            }

            $reversal = CashEntry::query()->create([
                'unit_id' => $locked->unit_id,
                'entry_date' => CarbonImmutable::now(AppTimezone::name())->toDateString(),
                'cash_account_id' => $locked->cash_account_id,
                'direction' => $locked->direction === CashAccount::IN ? CashAccount::OUT : CashAccount::IN,
                'amount' => $locked->amount,
                'cash_box' => $locked->cash_box,
                'cash_box_id' => $locked->cash_box_id,
                'funding_account_id' => $locked->funding_account_id,
                'reference_no' => $locked->reference_no,
                'counterparty' => $locked->counterparty,
                'description' => mb_substr('Koreksi: '.$locked->description, 0, 255),
                'source_type' => $locked->source_type,
                'source_id' => $locked->source_id,
                'reverses_entry_id' => $locked->id,
                'reversal_reason' => mb_substr($reason, 0, 255),
                'recorded_by' => $actor?->id,
                'created_at' => now(),
            ]);

            $this->audit->record('cash_entry.reversed', $locked, null, ['reversal_id' => $reversal->id, 'reason' => $reason], $actor?->id);

            return $reversal;
        });
    }

    /** Saldo satu rekening kas/bank: Buku Kas + jurnal manual (ADR-084), sama dengan Neraca hari ini. */
    public function cashBoxBalance(int $cashBoxId): int
    {
        $unitId = CashBox::query()->whereKey($cashBoxId)->value('unit_id');
        $manual = $unitId === null ? 0 : ($this->manualCash->balances((int) $unitId)[$cashBoxId] ?? 0);

        return $manual + (int) CashEntry::query()
            ->where('cash_box_id', $cashBoxId)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) AS balance")
            ->value('balance');
    }

    private function reverseTransferPair(CashEntry $locked, string $reason, ?User $actor, bool $allowNegative): CashEntry
    {
        $partner = $locked->source_id !== null
            ? CashEntry::query()->whereKey($locked->source_id)->lockForUpdate()->first()
            : CashEntry::query()->where('source_type', 'transfer')->where('source_id', $locked->id)->lockForUpdate()->first();

        $entries = $partner instanceof CashEntry ? [$locked, $partner] : [$locked];
        usort($entries, static fn (CashEntry $a, CashEntry $b): int => $a->id <=> $b->id);

        if ($partner instanceof CashEntry && ($partner->reverses_entry_id !== null || CashEntry::query()->where('reverses_entry_id', $partner->id)->exists())) {
            throw ValidationException::withMessages(['reason' => 'Entri pasangan mutasi ini sudah dikoreksi sebelumnya.']);
        }

        $inEntry = collect($entries)->first(fn (CashEntry $e): bool => $e->direction === CashAccount::IN);
        if (! $allowNegative && $inEntry instanceof CashEntry && $inEntry->cash_box_id !== null) {
            $box = CashBox::query()->whereKey($inEntry->cash_box_id)->lockForUpdate()->first();
            $available = $this->cashBoxBalance($inEntry->cash_box_id);
            if ($inEntry->amount > $available) {
                $boxName = $box instanceof CashBox ? $box->name : 'rekening tujuan';
                throw ValidationException::withMessages([
                    'reason' => "Saldo {$boxName} tinggal ".Money::format($available).', tidak cukup untuk membatalkan mutasi.',
                ]);
            }
        }

        $today = CarbonImmutable::now(AppTimezone::name())->toDateString();
        $now = now();
        $reversals = [];

        foreach ($entries as $item) {
            $rev = CashEntry::query()->create([
                'unit_id' => $item->unit_id,
                'entry_date' => $today,
                'cash_account_id' => $item->cash_account_id,
                'direction' => $item->direction === CashAccount::IN ? CashAccount::OUT : CashAccount::IN,
                'amount' => $item->amount,
                'cash_box' => $item->cash_box,
                'cash_box_id' => $item->cash_box_id,
                'funding_account_id' => $item->funding_account_id,
                'reference_no' => $item->reference_no,
                'counterparty' => $item->counterparty,
                'description' => mb_substr('Koreksi: '.$item->description, 0, 255),
                'source_type' => $item->source_type,
                'source_id' => $item->source_id,
                'reverses_entry_id' => $item->id,
                'reversal_reason' => mb_substr($reason, 0, 255),
                'recorded_by' => $actor?->id,
                'created_at' => $now,
            ]);
            $this->audit->record('cash_entry.reversed', $item, null, ['reversal_id' => $rev->id, 'reason' => $reason], $actor?->id);
            $reversals[$item->id] = $rev;
        }

        return $reversals[$locked->id];
    }

    /** Saldo satu sumber dana: masuk − keluar yang dibiayainya (termasuk koreksi). */
    public function fundingBalance(int $fundingAccountId): int
    {
        $row = CashEntry::query()
            ->where('funding_account_id', $fundingAccountId)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0) AS total_in")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) AS total_out")
            ->first();

        return (int) ($row?->getAttribute('total_in') ?? 0) - (int) ($row?->getAttribute('total_out') ?? 0);
    }

    /**
     * Saldo setiap pos pendapatan (sumber dana) di satu unit.
     *
     * @return array<int, int> funding_account_id => saldo
     */
    public function fundingBalances(int $unitId): array
    {
        return CashEntry::query()
            ->where('unit_id', $unitId)
            ->groupBy('funding_account_id')
            ->selectRaw("funding_account_id, SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END) AS balance")
            ->pluck('balance', 'funding_account_id')
            ->map(fn (mixed $v): int => (int) $v)
            ->all();
    }

    /** Pos akun sistem (mis. Pencairan BOS) dibuat sekali per unit dan dipakai ulang. */
    public function systemAccount(int $unitId, string $key, string $name, string $direction): CashAccount
    {
        $account = CashAccount::query()->firstOrCreate(
            ['unit_id' => $unitId, 'system_key' => $key],
            [
                'name' => $name,
                'direction' => $direction,
                'ledger_type' => CashAccount::defaultLedgerType($direction, $key),
                'is_active' => true,
            ],
        );

        if ($account->ledger_type === null) {
            $account->forceFill(['ledger_type' => CashAccount::defaultLedgerType($direction, $key)])->save();
        }
        if ($account->ledger_account_id === null || $key === CashAccount::SYSTEM_TRANSFER) {
            $this->ledgerAccounts->ensureCashAccountLedger($account);
        }

        return $account;
    }

    private function lockFunding(CashAccount $expense, int $fundingId): CashAccount
    {
        if ($fundingId === 0) {
            throw ValidationException::withMessages(['funding_account_id' => 'Pilih sumber dana yang membiayai pengeluaran ini.']);
        }

        $funding = CashAccount::query()->whereKey($fundingId)->lockForUpdate()->first();
        if (! $funding instanceof CashAccount || $funding->direction !== CashAccount::IN || $funding->unit_id !== $expense->unit_id) {
            throw ValidationException::withMessages(['funding_account_id' => 'Sumber dana harus pos pendapatan di unit yang sama.']);
        }

        $allowed = $expense->allowedFundingAccounts()->pluck('cash_accounts.id')->map(fn (mixed $id): int => (int) $id)->all();
        if ($allowed !== [] && ! in_array($funding->id, $allowed, true)) {
            throw ValidationException::withMessages([
                'funding_account_id' => "Pos {$expense->name} tidak boleh dibiayai dari {$funding->name} (lihat Alokasi Dana).",
            ]);
        }

        return $funding;
    }

    private static function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
