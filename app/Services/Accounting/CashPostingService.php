<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Domain\Payments\MidtransChannel;
use App\Enums\PaymentMethod;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\Student;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Support\AppTimezone;

/**
 * Posting otomatis uang siswa ke Buku Kas Umum (ADR-030 §9). Dipanggil di dalam transaksi yang
 * sama dengan pembayaran/isi saldo, jadi BKU tidak bisa berbeda dari tagihan dan dompet.
 * Idempoten: satu sumber hanya diposting sekali. Pos pendapatan dibuat otomatis per unit:
 * satu pos per jenis tagihan, dan "Titipan Saldo Kantin" (dana terikat milik siswa).
 */
final class CashPostingService
{
    public const string SOURCE_PAYMENT = 'payment';

    public const string SOURCE_TOPUP = 'wallet_topup';

    public function __construct(
        private readonly CashLedgerService $ledger,
        private readonly CashBoxService $cashBoxes,
        private readonly CashEntryDescriber $describer,
    ) {}

    public function postPayment(Payment $payment): void
    {
        if ($this->posted(self::SOURCE_PAYMENT, $payment->id)) {
            return;
        }
        $payment->loadMissing(['allocations.invoice.feeType', 'student', 'receiver']);
        $student = $payment->student;

        $groups = [];
        foreach ($payment->allocations as $alloc) {
            $feeType = $alloc->invoice->feeType;
            $groups[$feeType->id]['fee'] = $feeType;
            $groups[$feeType->id]['amount'] = ($groups[$feeType->id]['amount'] ?? 0) + $alloc->amount;
            $groups[$feeType->id]['invoices'][] = $alloc->invoice;
        }

        $cashBoxId = match ($payment->method) {
            PaymentMethod::Cash => $this->cashBoxes->defaultFor($student->unit_id, 'cash')->id,
            PaymentMethod::Midtrans => $this->cashBoxes->resolveForChannel($student->unit_id, $payment->channel, 'bank')->id,
            default => $this->cashBoxes->defaultFor($student->unit_id, 'bank')->id,
        };
        $classroomName = $this->describer->activeClassroomName($student->id);

        foreach ($groups as $group) {
            /** @var FeeType $fee */
            $fee = $group['fee'];
            /** @var list<Invoice> $invoices */
            $invoices = $group['invoices'];
            $this->ledger->record([
                'unit_id' => $student->unit_id,
                'entry_date' => $payment->paid_at->timezone(AppTimezone::name())->toDateString(),
                'cash_account_id' => $this->feeAccount($student->unit_id, $fee)->id,
                'amount' => $group['amount'],
                'cash_box_id' => $cashBoxId,
                'reference_no' => $payment->receipt_number,
                'counterparty' => $student->name,
                'description' => $this->describer->forStudentPayment($fee, $invoices, $student, $payment, $classroomName),
                'source_type' => self::SOURCE_PAYMENT,
                'source_id' => $payment->id,
            ], $payment->receiver);
        }
    }

    public function reversePayment(Payment $payment, string $reason, ?User $actor): void
    {
        $this->reverseSource(self::SOURCE_PAYMENT, $payment->id, 'Pembayaran dibatalkan: '.$reason, $actor);
    }

    public function postTopUp(WalletEntry $entry): void
    {
        if ($entry->amount <= 0 || $this->posted(self::SOURCE_TOPUP, $entry->id)) {
            return;
        }
        $student = Student::query()->whereKey((int) Wallet::query()->whereKey($entry->wallet_id)->value('student_id'))->firstOrFail();
        $online = ! str_starts_with($entry->idempotency_key, 'topup-cash:');
        $cashBoxId = $this->cashBoxes->defaultFor($student->unit_id, $online ? 'bank' : 'cash')->id;
        $channel = null;
        if ($online && $entry->reference_type === PaymentOrder::class && $entry->reference_id !== null) {
            $order = PaymentOrder::query()->find($entry->reference_id);
            if ($order instanceof PaymentOrder) {
                $channel = MidtransChannel::fromStatus($order->last_status_payload ?? []);
                $cashBoxId = $this->cashBoxes->resolveForChannel($student->unit_id, $channel, 'bank')->id;
            }
        }

        $this->ledger->record([
            'unit_id' => $student->unit_id,
            'entry_date' => $entry->created_at->timezone(AppTimezone::name())->toDateString(),
            'cash_account_id' => $this->walletAccount($student->unit_id)->id,
            'amount' => $entry->amount,
            'cash_box_id' => $cashBoxId,
            'reference_no' => 'TOPUP-'.$entry->id,
            'counterparty' => $student->name,
            'description' => $this->describer->forWalletTopup($student, $online, $channel),
            'source_type' => self::SOURCE_TOPUP,
            'source_id' => $entry->id,
        ], $entry->created_by !== null ? User::query()->find($entry->created_by) : null);
    }

    public function reverseTopUp(WalletEntry $topUp, string $reason, ?User $actor): void
    {
        $this->reverseSource(self::SOURCE_TOPUP, $topUp->id, 'Isi saldo dibatalkan: '.$reason, $actor);
    }

    public function feeAccount(int $unitId, FeeType $fee): CashAccount
    {
        return $this->ledger->systemAccount($unitId, 'fee_'.$fee->id, mb_substr('Pendapatan '.$fee->name, 0, 100), CashAccount::IN);
    }

    public function walletAccount(int $unitId): CashAccount
    {
        return $this->ledger->systemAccount($unitId, CashAccount::SYSTEM_WALLET_DEPOSIT, 'Titipan Saldo Kantin', CashAccount::IN);
    }

    /**
     * Pembalikan dari menu asal (kasir/dompet) tetap jalan walau dana sudah terpakai: uangnya memang
     * dikembalikan, jadi saldo sumber dana boleh minus dan terlihat di BKU.
     */
    private function reverseSource(string $type, int $id, string $reason, ?User $actor): void
    {
        $entries = CashEntry::query()->where('source_type', $type)->where('source_id', $id)->whereNull('reverses_entry_id')
            ->whereNotIn('id', CashEntry::query()->whereNotNull('reverses_entry_id')->select('reverses_entry_id'))->get();
        foreach ($entries as $entry) {
            $this->ledger->reverse($entry, $reason, $actor, allowNegative: true);
        }
    }

    private function posted(string $type, int $id): bool
    {
        return CashEntry::query()->where('source_type', $type)->where('source_id', $id)->whereNull('reverses_entry_id')->exists();
    }
}
