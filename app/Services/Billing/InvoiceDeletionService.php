<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentOrderStatus;
use App\Enums\TransferProofStatus;
use App\Models\CooperativeSale;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\PaymentOrderItem;
use App\Models\Student;
use App\Models\TransferProof;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penghapusan lunak (recycle bin) dan pemulihan tagihan siswa tanpa pembayaran (ADR-070 / T-2435).
 */
final class InvoiceDeletionService
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Satu sumber aturan kelayakan hapus/pulihkan untuk controller, service, dan UI.
     *
     * @return array{
     *   can_delete: bool,
     *   delete_blocked_reason: string|null,
     *   can_restore: bool,
     *   restore_blocked_reason: string|null
     * }
     */
    public function eligibility(Invoice $invoice): array
    {
        $deleteBlockedReason = $this->resolveDeleteBlockedReason($invoice);
        $restoreBlockedReason = $this->resolveRestoreBlockedReason($invoice);

        return [
            'can_delete' => $deleteBlockedReason === null,
            'delete_blocked_reason' => $deleteBlockedReason,
            'can_restore' => $restoreBlockedReason === null,
            'restore_blocked_reason' => $restoreBlockedReason,
        ];
    }

    public function softDelete(User $actor, Invoice $invoice, string $reason): Invoice
    {
        $cleanReason = trim($reason);

        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan penghapusan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($actor, $invoice, $cleanReason): Invoice {
            Student::query()->whereKey($invoice->student_id)->lockForUpdate()->first();
            $locked = Invoice::withTrashed()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            $blockedReason = $this->resolveDeleteBlockedReason($locked);
            if ($blockedReason !== null) {
                throw ValidationException::withMessages([
                    'invoice' => $blockedReason,
                ]);
            }

            $before = [
                'status' => $locked->status->value,
                'amount' => $locked->amount,
                'adjustment_total' => $locked->adjustment_total,
                'paid_total' => $locked->paid_total,
                'period' => $locked->period?->toDateString(),
            ];

            $locked->deleted_by = $actor->id;
            $locked->delete_reason = $cleanReason;
            $locked->save();
            $locked->delete();

            $this->audit->record(
                action: 'invoice.soft_deleted',
                subject: $locked,
                before: $before,
                after: [
                    'deleted_at' => $locked->deleted_at?->toIso8601String(),
                    'deleted_by' => $actor->id,
                    'delete_reason' => $cleanReason,
                ],
                userId: $actor->id,
            );

            return $locked;
        });
    }

    public function restore(User $actor, Invoice $invoice, ?string $reason = null): Invoice
    {
        $cleanReason = trim((string) $reason);

        return DB::transaction(function () use ($actor, $invoice, $cleanReason): Invoice {
            Student::query()->whereKey($invoice->student_id)->lockForUpdate()->first();
            $locked = Invoice::withTrashed()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            $blockedReason = $this->resolveRestoreBlockedReason($locked);
            if ($blockedReason !== null) {
                throw ValidationException::withMessages([
                    'invoice' => $blockedReason,
                ]);
            }

            $before = [
                'deleted_at' => $locked->deleted_at?->toIso8601String(),
                'deleted_by' => $locked->deleted_by,
                'delete_reason' => $locked->delete_reason,
            ];

            $locked->restore();
            $locked->deleted_by = null;
            $locked->delete_reason = null;
            $locked->save();

            $this->audit->record(
                action: 'invoice.restored',
                subject: $locked,
                before: $before,
                after: [
                    'status' => $locked->status->value,
                    'period' => $locked->period?->toDateString(),
                    'reason' => $cleanReason !== '' ? $cleanReason : null,
                ],
                userId: $actor->id,
            );

            return $locked;
        });
    }

    private function resolveDeleteBlockedReason(Invoice $invoice): ?string
    {
        if ($invoice->trashed()) {
            return 'Tagihan ini sudah berada di tempat sampah.';
        }

        if ($invoice->paid_total > 0 || in_array($invoice->status, [InvoiceStatus::Paid, InvoiceStatus::Partial], true)) {
            return 'Tagihan yang sudah memiliki pembayaran tidak dapat dihapus.';
        }

        if (PaymentAllocation::query()->where('invoice_id', $invoice->id)->exists()) {
            return 'Tagihan yang memiliki riwayat alokasi pembayaran tidak dapat dihapus.';
        }

        $hasActiveOrPaidOrder = PaymentOrderItem::query()
            ->where('invoice_id', $invoice->id)
            ->whereHas('order', static fn ($q) => $q->whereIn('status', [
                PaymentOrderStatus::Pending->value,
                PaymentOrderStatus::Paid->value,
            ]))
            ->exists();

        if ($hasActiveOrPaidOrder) {
            return 'Tagihan sedang menunggu atau sudah dibayar melalui pembayaran online Midtrans.';
        }

        $hasActiveOrApprovedProof = TransferProof::query()
            ->where('invoice_id', $invoice->id)
            ->whereIn('status', [
                TransferProofStatus::Pending->value,
                TransferProofStatus::Approved->value,
            ])
            ->exists();

        if ($hasActiveOrApprovedProof) {
            return 'Tagihan memiliki bukti transfer yang sedang ditinjau atau sudah disetujui.';
        }

        if (CooperativeSale::query()->where('invoice_id', $invoice->id)->exists()) {
            return 'Tagihan dari transaksi koperasi tidak dapat dihapus dari menu tagihan.';
        }

        return null;
    }

    private function resolveRestoreBlockedReason(Invoice $invoice): ?string
    {
        if (! $invoice->trashed()) {
            return 'Tagihan ini masih aktif.';
        }

        if ($invoice->period !== null) {
            $conflict = Invoice::query()
                ->where('student_id', $invoice->student_id)
                ->where('fee_type_id', $invoice->fee_type_id)
                ->whereDate('period', $invoice->period->toDateString())
                ->exists();

            if ($conflict) {
                return 'Tidak dapat memulihkan karena tagihan aktif untuk siswa, jenis tagihan, dan periode yang sama sudah ada.';
            }
        }

        return null;
    }
}
