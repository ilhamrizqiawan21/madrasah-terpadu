<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\TransferProofStatus;
use App\Models\TransferProof;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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

    /**
     * Label bukti yang ditutup otomatis: jalur yang melunasi tagihannya (pembayaran terakhir yang tidak dibatalkan).
     *
     * @param  Collection<int, TransferProof>  $proofs
     * @return array<int, string>
     */
    public function settledVia(Collection $proofs): array
    {
        $closed = $proofs->filter(static fn (TransferProof $p): bool => $p->status === TransferProofStatus::Closed);
        if ($closed->isEmpty()) {
            return [];
        }

        $methodByInvoice = DB::table('payment_allocations')
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->whereIn('payment_allocations.invoice_id', $closed->pluck('invoice_id')->unique()->all())
            ->whereNull('payments.reversed_at')
            ->orderBy('payments.id')
            ->get(['payment_allocations.invoice_id', 'payments.method'])
            ->mapWithKeys(static fn (object $row): array => [(int) $row->invoice_id => (string) $row->method])
            ->all();

        $labels = [];
        foreach ($closed as $proof) {
            $method = $methodByInvoice[$proof->invoice_id] ?? null;
            if ($method !== null) {
                $labels[$proof->id] = $method === PaymentMethod::Midtrans->value ? 'Lunas via Midtrans' : 'Lunas via kasir';
            }
        }

        return $labels;
    }
}
