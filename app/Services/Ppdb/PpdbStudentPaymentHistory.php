<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\Student;
use App\Support\AppTimezone;

/**
 * Riwayat pembayaran PPDB (biaya formulir + uang pangkal) milik siswa hasil konversi, untuk Kartu SPP (ADR-068).
 * Hanya membaca: tidak membuat tagihan/pembayaran baru dan tidak ikut ringkasan tagihan kartu.
 */
final class PpdbStudentPaymentHistory
{
    /**
     * @return list<array{
     *     registration_number: string,
     *     wave_name: string,
     *     fee: array{amount: int, paid_at: string, method: string, reference: string|null}|null,
     *     entrance_bills: list<array{
     *         id: int, lines: list<array{label: string, amount: int}>, amount: int, includes_spp: bool,
     *         issued_at: string, due_at: string, paid_at: string|null, method: string|null, reference: string|null,
     *         voided: bool, void_reason: string|null
     *     }>
     * }>
     */
    public function forStudent(Student $student): array
    {
        $applicants = PpdbApplicant::query()
            ->with(['wave:id,name', 'entranceBills'])
            ->where('student_id', $student->id)
            ->orderBy('id')
            ->get();

        if ($applicants->isEmpty()) {
            return [];
        }

        $orders = PaymentOrder::query()
            ->where(fn ($q) => $q->whereIn('ppdb_applicant_id', $applicants->modelKeys())
                ->orWhereIn('ppdb_entrance_bill_id', $applicants->flatMap(fn (PpdbApplicant $a): array => $a->entranceBills->modelKeys())->all()))
            ->where('status', PaymentOrderStatus::Paid->value)
            ->get(['id', 'order_id', 'purpose', 'ppdb_applicant_id', 'ppdb_entrance_bill_id', 'payment_type']);

        $history = $applicants->map(function (PpdbApplicant $a) use ($orders): array {
            $feeOrder = $orders->first(fn (PaymentOrder $o): bool => $o->ppdb_applicant_id === $a->id && $o->purpose === PaymentOrderPurpose::PpdbFee);

            return [
                'registration_number' => $a->registration_number,
                'wave_name' => $a->wave->name,
                'fee' => $a->fee_paid_at === null || $a->fee_amount <= 0 ? null : [
                    'amount' => $a->fee_amount,
                    'paid_at' => $a->fee_paid_at->timezone(AppTimezone::name())->toIso8601String(),
                    'method' => $feeOrder !== null ? self::onlineLabel($feeOrder) : 'Tunai di kantor',
                    'reference' => $feeOrder?->order_id,
                ],
                'entrance_bills' => array_values($a->entranceBills->map(function (PpdbEntranceBill $b) use ($orders): array {
                    $order = $b->payment_order_id === null ? null : $orders->firstWhere('id', $b->payment_order_id);

                    return [
                        'id' => $b->id,
                        'lines' => $b->lines(),
                        'amount' => $b->amount,
                        'includes_spp' => $b->spp_period !== null,
                        'issued_at' => $b->issued_at->timezone(AppTimezone::name())->toIso8601String(),
                        'due_at' => $b->due_at->timezone(AppTimezone::name())->toIso8601String(),
                        'paid_at' => $b->paid_at?->timezone(AppTimezone::name())->toIso8601String(),
                        'method' => ! $b->isPaid() ? null : ($b->payment_order_id !== null ? ($order !== null ? self::onlineLabel($order) : 'Online (Midtrans)') : 'Tunai di kantor'),
                        'reference' => $order?->order_id,
                        'voided' => $b->isVoided(),
                        'void_reason' => $b->void_reason,
                    ];
                })->all()),
            ];
        })->all();

        return array_values($history);
    }

    private static function onlineLabel(PaymentOrder $order): string
    {
        return $order->payment_type !== null && $order->payment_type !== ''
            ? 'Online (Midtrans · '.str_replace('_', ' ', $order->payment_type).')'
            : 'Online (Midtrans)';
    }
}
