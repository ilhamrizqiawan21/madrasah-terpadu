<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\User;
use App\Models\ZisTransaction;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ZIS sebagai dana amanah (ADR-030 §6): tiap kategori punya pos pendapatan sistem sendiri, jadi saldo
 * per kategori dijaga CashLedgerService (penyaluran tidak bisa melebihi saldo kategorinya, penerimaan
 * yang sudah disalurkan tidak bisa dibatalkan). Dana ZIS tidak bisa dibelanjakan dari Buku Kas Umum.
 */
final class ZisService
{
    public const string SOURCE_RECEIPT = 'zis_receipt';

    public const string SOURCE_DISTRIBUTION = 'zis_distribution';

    public function __construct(
        private readonly CashLedgerService $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function categoryAccount(int $unitId, string $category): CashAccount
    {
        return $this->ledger->systemAccount($unitId, ZisTransaction::systemKey($category), 'ZIS · '.ZisTransaction::CATEGORIES[$category], CashAccount::IN);
    }

    public function distributionAccount(int $unitId): CashAccount
    {
        return $this->ledger->systemAccount($unitId, CashAccount::SYSTEM_ZIS_DISTRIBUTION, 'Penyaluran ZIS', CashAccount::OUT);
    }

    /**
     * @param  array{unit_id: int, kind: string, category: string, transaction_date: string, amount: int, cash_box_id: int, party_type: string, party_name: string, reference_no?: string|null, notes?: string|null}  $data
     */
    public function record(array $data, User $actor): ZisTransaction
    {
        $isReceipt = $data['kind'] === ZisTransaction::RECEIPT;
        $types = $isReceipt ? ZisTransaction::DONOR_TYPES : ZisTransaction::RECIPIENT_TYPES;
        if (! isset($types[$data['party_type']])) {
            throw ValidationException::withMessages(['party_type' => 'Pilih '.($isReceipt ? 'asal dana' : 'golongan penerima').'.']);
        }

        return DB::transaction(function () use ($data, $actor, $isReceipt): ZisTransaction {
            $category = ZisTransaction::CATEGORIES[$data['category']];
            $notes = self::clean($data['notes'] ?? null);
            $party = trim($data['party_name']);
            $fund = $this->categoryAccount($data['unit_id'], $data['category']);

            $entry = $this->ledger->record([
                'unit_id' => $data['unit_id'], 'entry_date' => $data['transaction_date'],
                'cash_account_id' => $isReceipt ? $fund->id : $this->distributionAccount($data['unit_id'])->id,
                'funding_account_id' => $fund->id,
                'amount' => $data['amount'], 'cash_box_id' => $data['cash_box_id'],
                'reference_no' => $data['reference_no'] ?? null, 'counterparty' => $party,
                'description' => mb_substr(($isReceipt ? "Penerimaan {$category}" : "Penyaluran {$category}")
                    .($notes !== null ? ': '.$notes : ''), 0, 255),
                'source_type' => $isReceipt ? self::SOURCE_RECEIPT : self::SOURCE_DISTRIBUTION,
            ], $actor);

            $trx = ZisTransaction::query()->create([
                'unit_id' => $data['unit_id'], 'kind' => $data['kind'], 'category' => $data['category'],
                'transaction_date' => $entry->entry_date->toDateString(), 'amount' => $entry->amount, 'cash_box' => $entry->cash_box,
                'party_type' => $data['party_type'], 'party_name' => $party, 'reference_no' => $entry->reference_no,
                'notes' => self::clean($data['notes'] ?? null), 'cash_entry_id' => $entry->id, 'recorded_by' => $actor->id,
            ]);
            $this->audit->record("zis.{$trx->kind}", $trx, null, ['category' => $trx->category, 'amount' => $trx->amount], $actor->id);

            return $trx;
        });
    }

    public function cancel(ZisTransaction $trx, string $reason, User $actor): void
    {
        DB::transaction(function () use ($trx, $reason, $actor): void {
            $locked = ZisTransaction::query()->whereKey($trx->id)->lockForUpdate()->firstOrFail();
            if ($locked->cancelled_at !== null) {
                throw ValidationException::withMessages(['reason' => 'Transaksi ini sudah dibatalkan.']);
            }

            $this->ledger->reverse(CashEntry::query()->findOrFail($locked->cash_entry_id), $reason, $actor);
            $locked->update(['cancelled_at' => now(), 'cancel_reason' => mb_substr(trim($reason), 0, 255)]);
            $this->audit->record('zis.cancelled', $locked, null, ['reason' => $reason], $actor->id);
        });
    }

    /**
     * Saldo setiap kategori di satu unit.
     *
     * @return array<string, int>
     */
    public function balances(int $unitId): array
    {
        $out = [];
        foreach (array_keys(ZisTransaction::CATEGORIES) as $category) {
            $out[$category] = $this->ledger->fundingBalance($this->categoryAccount($unitId, $category)->id);
        }

        return $out;
    }

    private static function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
