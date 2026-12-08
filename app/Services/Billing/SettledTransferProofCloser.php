<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\TransferProofStatus;
use App\Models\TransferProof;
use App\Services\Audit\AuditLogger;

/**
 * Menutup bukti transfer yang masih menunggu verifikasi bila tagihannya sudah lunas
 * lewat jalur lain (Midtrans atau kasir), agar bendahara tidak memverifikasi tagihan yang sudah dibayar.
 */
final class SettledTransferProofCloser
{
    public const string REASON = 'Tagihan sudah lunas, bukti tidak perlu diverifikasi.';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<int>|null  $invoiceIds  null = periksa semua bukti yang menunggu.
     */
    public function close(?array $invoiceIds = null): int
    {
        $proofs = TransferProof::query()
            ->where('status', TransferProofStatus::Pending->value)
            ->when($invoiceIds !== null, fn ($q) => $q->whereIn('invoice_id', $invoiceIds))
            ->whereHas('invoice', fn ($q) => $q->whereNotIn('status', [
                InvoiceStatus::Unpaid->value,
                InvoiceStatus::Partial->value,
            ]))
            ->get();

        foreach ($proofs as $proof) {
            $proof->update([
                'status' => TransferProofStatus::Closed,
                'rejection_reason' => self::REASON,
                'reviewed_by' => null,
                'reviewed_at' => now(),
            ]);

            $this->audit->record(
                action: 'transfer_proof.closed',
                subject: $proof,
                before: ['status' => TransferProofStatus::Pending->value],
                after: ['status' => TransferProofStatus::Closed->value],
            );
        }

        return $proofs->count();
    }
}
