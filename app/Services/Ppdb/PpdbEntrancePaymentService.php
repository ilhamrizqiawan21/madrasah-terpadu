<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Domain\Payments\MidtransChannel;
use App\Enums\NotificationCategory;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Models\CashBox;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\User;
use App\Notifications\PpdbStatusNotification;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Accounting\CashPostingService;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\Money;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PpdbEntrancePaymentService
{
    public const SOURCE = 'ppdb_entrance_fee';

    public function __construct(private readonly AuditLogger $audit, private readonly CashLedgerService $ledger, private readonly CashBoxService $boxes, private readonly CashPostingService $cashPosting, private readonly PpdbReregistrationPolicy $reregistration) {}

    /**
     * @template T
     *
     * @param  Closure(PpdbEntranceBill, PpdbApplicant): T  $action
     * @return T
     */
    public function withLockedBill(PpdbEntranceBill $bill, Closure $action): mixed
    {
        $lockedBillMeta = PpdbEntranceBill::query()->findOrFail($bill->id);
        $owner = PpdbApplicant::withTrashed()->findOrFail($lockedBillMeta->ppdb_applicant_id);

        return DB::transaction(function () use ($bill, $owner, $action): mixed {
            $wave = PpdbWave::query()->whereKey($owner->ppdb_wave_id)->lockForUpdate()->firstOrFail();
            $applicant = PpdbApplicant::withTrashed()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $locked = PpdbEntranceBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($applicant->ppdb_wave_id !== $wave->id || $applicant->unit_id !== $wave->unit_id || $locked->ppdb_applicant_id !== $applicant->id) {
                throw ValidationException::withMessages(['bill' => 'Tagihan tidak cocok dengan pendaftaran.']);
            }
            $applicant->setRelation('wave', $wave);

            return $action($locked, $applicant);
        });
    }

    public function assertPayable(PpdbEntranceBill $bill, PpdbApplicant $applicant): void
    {
        if ($bill->isVoided()) {
            throw ValidationException::withMessages(['bill' => 'Tagihan daftar ulang sudah dibatalkan.']);
        }
        $applicant->assertNotDisqualified();
        $applicant->assertNotExpired();
        if ($applicant->wave->flow !== PpdbFlow::Staged || ! $applicant->isResultAnnounced() || $applicant->decision !== 'passed') {
            throw ValidationException::withMessages(['bill' => 'Uang pangkal hanya dapat dibayar setelah dinyatakan lulus.']);
        }
        if ($applicant->wave->reregistration_final_on !== null) {
            $reason = $this->reregistration->rejectionReason($applicant->wave, $bill, CarbonImmutable::now(PpdbInterviewCalendar::TIMEZONE));
            if ($reason !== null) {
                throw ValidationException::withMessages(['bill' => $reason.'.']);
            }
        } elseif ($bill->isOverdue() && $bill->late_approved_at === null) {
            throw ValidationException::withMessages(['bill' => 'Pembayaran setelah tenggat memerlukan persetujuan panitia.']);
        }
    }

    public function approveLate(PpdbEntranceBill $bill, string $reason, User $actor): PpdbEntranceBill
    {
        return $this->withLockedBill($bill, function (PpdbEntranceBill $locked, PpdbApplicant $applicant) use ($reason, $actor): PpdbEntranceBill {
            $this->authorize($applicant, $actor, true);
            if ($applicant->wave->reregistration_final_on !== null) {
                throw ValidationException::withMessages(['bill' => 'Pembayaran terlambat mengikuti kuota dan batas akhir daftar ulang.']);
            }
            if (trim($reason) === '' || mb_strlen($reason) > 1000 || $locked->paid_at !== null || $locked->isVoided()) {
                throw ValidationException::withMessages(['reason' => 'Alasan persetujuan wajib diisi, maksimal 1000 karakter, untuk tagihan aktif belum lunas.']);
            }
            $applicant->assertNotDisqualified();
            if ($applicant->decision !== 'passed' || ! $applicant->isResultAnnounced()) {
                throw ValidationException::withMessages(['bill' => 'Pendaftaran belum dinyatakan lulus.']);
            }
            if ($locked->late_approved_at !== null) {
                return $locked;
            }
            $locked->forceFill(['late_approved_at' => CarbonImmutable::now(AppTimezone::name()), 'late_approved_by' => $actor->id, 'late_approval_reason' => trim($reason)])->save();
            $this->audit->record('ppdb.entrance_late_approved', $locked, null, $locked->only(['late_approved_at', 'late_approved_by', 'late_approval_reason']), $actor->id);

            return $locked;
        });
    }

    public function payCash(PpdbEntranceBill $bill, int $cashBoxId, User $actor): PpdbEntranceBill
    {
        return $this->withLockedBill($bill, function (PpdbEntranceBill $locked, PpdbApplicant $applicant) use ($cashBoxId, $actor): PpdbEntranceBill {
            $this->authorize($applicant, $actor);
            if ($locked->paid_at !== null) {
                return $locked;
            }
            $this->assertPayable($locked, $applicant);
            if (PaymentOrder::query()->where('ppdb_entrance_bill_id', $locked->id)->where('purpose', PaymentOrderPurpose::PpdbEntranceFee->value)->where('status', PaymentOrderStatus::Paid->value)->exists()) {
                throw ValidationException::withMessages(['bill' => 'Dana Midtrans sudah terkonfirmasi. Selesaikan rekonsiliasi sebelum menerima pembayaran baru.']);
            }
            $box = CashBox::query()->whereKey($cashBoxId)->firstOrFail();
            $this->receive($locked, $applicant, $box, CarbonImmutable::now(AppTimezone::name()), $actor);

            return $locked;
        });
    }

    /** Hanya dipanggil pemroses setelah status dan nominal dikonfirmasi Get Status. */
    public function settleGateway(PaymentOrder $order): string
    {
        $order = PaymentOrder::query()->findOrFail($order->id);
        if ($order->status !== PaymentOrderStatus::Paid) {
            return 'needs_review';
        }
        $bill = PpdbEntranceBill::query()->find($order->ppdb_entrance_bill_id);
        if ($bill === null || $order->purpose !== PaymentOrderPurpose::PpdbEntranceFee || $bill->ppdb_applicant_id !== $order->ppdb_applicant_id || $bill->amount !== $order->gross_amount) {
            return 'needs_review';
        }

        return $this->withLockedBill($bill, function (PpdbEntranceBill $locked, PpdbApplicant $applicant) use ($order): string {
            if ($locked->paid_at !== null) {
                return $locked->payment_order_id === $order->id ? 'duplicate' : 'overpaid';
            }
            if ($locked->isVoided()) {
                return 'overpaid';
            }
            $paidAt = $this->gatewayPaidAt($order);
            if ($applicant->wave->reregistration_final_on !== null) {
                $reason = $applicant->disqualified_at !== null
                    ? $applicant->disqualification_reason
                    : $this->reregistration->rejectionReason($applicant->wave, $locked, $paidAt);
                if ($reason === PpdbReregistrationPolicy::AFTER_DEADLINE) {
                    return 'reregistration_final_deadline';
                }
                if ($reason === PpdbReregistrationPolicy::QUOTA_FULL) {
                    return 'reregistration_quota_full';
                }
            }
            if ($applicant->disqualified_at !== null || $applicant->decision !== 'passed' || $applicant->wave->flow !== PpdbFlow::Staged || ! $applicant->isResultAnnounced()) {
                return 'needs_review';
            }
            if ($applicant->wave->hasAcademicYearStartedAt($paidAt)) {
                if ($applicant->wave->reregistration_final_on !== null) {
                    return 'reregistration_final_deadline';
                }
                $this->recordExpiredGatewayPayment($locked, $applicant, $order, $paidAt);

                return 'expired_payment';
            }
            if ($applicant->wave->reregistration_final_on === null && $paidAt->gt($locked->due_at) && $locked->late_approved_at === null) {
                return 'late_payment';
            }
            $channel = MidtransChannel::fromStatus($order->last_status_payload ?? []);
            $box = $this->boxes->resolveForChannel($applicant->unit_id, $channel, CashBox::KIND_BANK);
            $this->receive($locked, $applicant, $box, $paidAt, null, $order);

            return 'paid';
        });
    }

    private function recordExpiredGatewayPayment(PpdbEntranceBill $bill, PpdbApplicant $applicant, PaymentOrder $order, CarbonImmutable $paidAt): void
    {
        $channel = MidtransChannel::fromStatus($order->last_status_payload ?? []);
        $box = $this->boxes->resolveForChannel($applicant->unit_id, $channel, CashBox::KIND_BANK);
        $this->receive($bill, $applicant, $box, $paidAt, null, $order);
        $this->audit->record('ppdb.payment_after_expiry', $bill, null, ['payment_order_id' => $order->id, 'paid_at' => $paidAt], null);
    }

    private function gatewayPaidAt(PaymentOrder $order): CarbonImmutable
    {
        $payload = $order->last_status_payload ?? [];
        $key = ($payload['transaction_status'] ?? null) === 'capture' ? 'transaction_time' : 'settlement_time';
        $value = $payload[$key] ?? null;
        if (is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d H:i:s')) {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $value, 'Asia/Jakarta');
            if ($parsed instanceof CarbonImmutable && $parsed->format('Y-m-d H:i:s') === $value && $parsed->lte(CarbonImmutable::now())) {
                return $parsed->setTimezone(AppTimezone::name());
            }
        }

        return CarbonImmutable::now(AppTimezone::name());
    }

    private function receive(PpdbEntranceBill $bill, PpdbApplicant $applicant, CashBox $box, CarbonImmutable $paidAt, ?User $actor, ?PaymentOrder $order = null): void
    {
        $channel = $order !== null ? MidtransChannel::fromStatus($order->last_status_payload ?? []) : null;
        $method = $order !== null ? 'Midtrans'.($channel !== null ? ' · '.MidtransChannel::label($channel) : '') : ($box->kind === CashBox::KIND_CASH ? 'Tunai' : 'Transfer');
        $cashData = [
            'unit_id' => $applicant->unit_id,
            'entry_date' => $paidAt->toDateString(),
            'cash_box_id' => $box->id,
            'reference_no' => $order->order_id ?? 'PANGKAL-'.$bill->id,
            'counterparty' => $applicant->name,
            'source_id' => $bill->id,
        ];
        $description = "{$applicant->wave->name} · {$applicant->name} ({$applicant->registration_number}) · {$method}";
        $entry = $this->ledger->record([
            ...$cashData,
            'cash_account_id' => $this->ledger->systemAccount($applicant->unit_id, self::SOURCE, 'Uang Pangkal PPDB', 'in')->id,
            'amount' => $bill->entranceAmount(),
            'description' => mb_substr("Uang pangkal PPDB {$description}", 0, 255),
            'source_type' => self::SOURCE,
        ], $actor);
        if ($bill->sppFeeType !== null) {
            $this->ledger->record([
                ...$cashData,
                'cash_account_id' => $this->cashPosting->feeAccount($applicant->unit_id, $bill->sppFeeType)->id,
                'amount' => $bill->spp_amount,
                'description' => mb_substr("SPP bulan pertama PPDB {$description}", 0, 255),
                'source_type' => 'ppdb_first_month_spp',
            ], $actor);
        }
        $bill->forceFill(['paid_at' => $paidAt, 'cash_entry_id' => $entry->id, 'payment_order_id' => $order?->id, 'paid_by' => $actor?->id])->save();
        $this->audit->record('ppdb.entrance_paid', $bill, null, $bill->only(['amount', 'paid_at', 'cash_entry_id', 'payment_order_id', 'paid_by']), $actor?->id);
        $this->reregistration->disqualifyLocked($applicant->wave);
        $title = $bill->spp_amount > 0 ? 'Daftar Ulang PPDB' : 'Uang Pangkal PPDB';
        app(PpdbPortalService::class)->notifyApplicantAndGuardian($applicant, new PpdbStatusNotification(
            "{$title} Lunas", $title.' sebesar '.Money::format($bill->amount).' telah lunas.',
            route('student.portal.billing'), 'ppdb-entrance-paid-'.$bill->id, NotificationCategory::Billing,
        ));
    }

    private function authorize(PpdbApplicant $applicant, User $actor, bool $approval = false): void
    {
        $allowed = $actor->can(Permission::StudentsManage->value) || (! $approval && $actor->can(Permission::PaymentsReceive->value));
        if (! $allowed || ! UnitScope::allows($actor, $applicant->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak memproses uang pangkal di unit ini.');
        }
    }
}
