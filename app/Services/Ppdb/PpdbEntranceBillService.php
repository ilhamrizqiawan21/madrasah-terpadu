<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Models\CashEntry;
use App\Models\FeeType;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PpdbEntranceBillService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Rincian uang pangkal per kelamin (ADR-059). Semua komponen masuk satu pos kas Uang Pangkal PPDB;
     * total per kelamin disalin ke kolom nominal lama agar penerbitan dan pemeriksaan siap tetap sama.
     *
     * @param  array{L: list<array{name: string, amount: int}>, P: list<array{name: string, amount: int}>}  $components
     */
    public function configureComponents(PpdbWave $wave, array $components, User $actor, ?int $sppFeeTypeId = null, ?int $sppAmount = null): PpdbWave
    {
        return DB::transaction(function () use ($wave, $components, $actor, $sppFeeTypeId, $sppAmount): PpdbWave {
            $locked = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            $this->authorize($locked, $actor);
            if ($locked->flow !== PpdbFlow::Staged || $locked->announced_at !== null) {
                throw ValidationException::withMessages(['components' => 'Uang pangkal hanya dapat diatur sebelum pengumuman alur bertahap.']);
            }
            $clean = [];
            foreach (['L', 'P'] as $gender) {
                $clean[$gender] = array_map(static fn (array $line): array => [
                    'name' => trim($line['name']),
                    'amount' => $line['amount'],
                ], $components[$gender]);
                if ($clean[$gender] === [] || array_filter($clean[$gender], static fn (array $line): bool => $line['name'] === '' || $line['amount'] <= 0) !== []) {
                    throw ValidationException::withMessages(["components.{$gender}" => 'Setiap komponen wajib punya nama dan nominal positif.']);
                }
            }
            if ($sppFeeTypeId !== null) {
                $this->selectSpp($locked->unit_id, $sppFeeTypeId);
            }
            if ($sppAmount !== null && ($sppFeeTypeId === null || $sppAmount <= 0)) {
                throw ValidationException::withMessages(['spp_amount' => 'Nominal SPP harus positif dan memakai jenis SPP.']);
            }
            $male = array_sum(array_column($clean['L'], 'amount'));
            $fields = ['entrance_fee', 'entrance_fee_male', 'entrance_fee_female', 'entrance_components', 'spp_fee_type_id', 'spp_amount'];
            $before = $locked->only($fields);
            $locked->forceFill([
                'entrance_fee' => $male,
                'entrance_fee_male' => $male,
                'entrance_fee_female' => array_sum(array_column($clean['P'], 'amount')),
                'entrance_components' => $clean,
                'spp_fee_type_id' => $sppFeeTypeId,
                'spp_amount' => $sppFeeTypeId === null ? null : $sppAmount,
            ])->save();
            $this->audit->record('ppdb.entrance_fee_configured', $locked, $before, $locked->only($fields), $actor->id);

            return $locked;
        });
    }

    /** Nominal tunggal tanpa rincian (sebelum ADR-059); menghapus rincian komponen yang ada. */
    public function configureFee(PpdbWave $wave, int $amount, User $actor, ?int $maleAmount = null, ?int $femaleAmount = null, ?int $sppFeeTypeId = null): PpdbWave
    {
        return DB::transaction(function () use ($wave, $amount, $actor, $maleAmount, $femaleAmount, $sppFeeTypeId): PpdbWave {
            $locked = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            $this->authorize($locked, $actor);
            if ($locked->flow !== PpdbFlow::Staged || $locked->announced_at !== null || $amount <= 0) {
                throw ValidationException::withMessages(['entrance_fee' => 'Nominal uang pangkal harus positif dan hanya dapat diatur sebelum pengumuman alur bertahap.']);
            }
            if (($maleAmount !== null && $maleAmount <= 0) || ($femaleAmount !== null && $femaleAmount <= 0)) {
                throw ValidationException::withMessages(['entrance_fee' => 'Nominal uang pangkal harus positif.']);
            }
            if ($sppFeeTypeId !== null) {
                $this->selectSpp($locked->unit_id, $sppFeeTypeId);
            }
            $fields = ['entrance_fee', 'entrance_fee_male', 'entrance_fee_female', 'spp_fee_type_id'];
            $before = $locked->only($fields);
            $locked->forceFill(['entrance_fee' => $amount, 'entrance_fee_male' => $maleAmount, 'entrance_fee_female' => $femaleAmount, 'entrance_components' => null, 'spp_fee_type_id' => $sppFeeTypeId, 'spp_amount' => null])->save();
            $this->audit->record('ppdb.entrance_fee_configured', $locked, $before, $locked->only($fields), $actor->id);

            return $locked;
        });
    }

    /** Dipanggil dalam transaksi pengumuman atau koreksi kelulusan; kunci gelombang selalu lebih dulu. */
    public function issueForWave(PpdbWave $wave, User $actor): int
    {
        return DB::transaction(function () use ($wave, $actor): int {
            $locked = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            $this->authorize($locked, $actor);
            if ($locked->flow !== PpdbFlow::Staged) {
                return 0;
            }
            $locked->loadMissing('academicYear');
            if ($locked->hasAcademicYearStarted()) {
                return 0;
            }
            if ($locked->announced_at === null) {
                throw ValidationException::withMessages(['wave' => 'Uang pangkal hanya ditagihkan setelah hasil diumumkan.']);
            }
            $eligible = PpdbApplicant::query()->where('ppdb_wave_id', $locked->id)
                ->where('decision', 'passed')->whereNull('disqualified_at')->whereDoesntHave('entranceBill');
            $issuing = $eligible->exists();
            if ($locked->entrance_fee === null && $issuing) {
                throw ValidationException::withMessages(['entrance_fee' => 'Atur nominal uang pangkal sebelum mengumumkan pendaftar lulus.']);
            }
            $due = $locked->entrance_fee_due_at ?? $locked->announced_at->setTimezone(AppTimezone::name())->addMonthNoOverflow();
            if ($locked->entrance_fee_due_at === null) {
                $locked->forceFill(['entrance_fee_due_at' => $due])->save();
            }
            $spp = $issuing ? $this->sppFor($locked) : null;

            $count = 0;
            $eligible->orderBy('id')->lockForUpdate()->chunkById(100, function ($applicants) use ($locked, $actor, $spp, $due, &$count): void {
                foreach ($applicants as $applicant) {
                    $this->createBill($locked, $applicant, $spp, $due, $actor);
                    $count++;
                }
            });

            return $count;
        });
    }

    /**
     * Terbitkan tagihan daftar ulang satu pendaftar yang baru diumumkan lulus (ADR-060). Pemanggil memegang
     * kunci gelombang dan pendaftar. Tenggat standar 1 bulan dihitung dari pengumuman pendaftar ini.
     */
    public function issueForApplicant(PpdbWave $lockedWave, PpdbApplicant $lockedApplicant, User $actor): ?PpdbEntranceBill
    {
        if ($lockedWave->flow !== PpdbFlow::Staged || $lockedApplicant->decision !== 'passed' || $lockedApplicant->disqualified_at !== null
            || $lockedApplicant->result_announced_at === null) {
            return null;
        }
        $lockedWave->loadMissing('academicYear');
        if ($lockedWave->hasAcademicYearStarted()) {
            return null;
        }
        $existing = $lockedApplicant->entranceBill()->first();
        if ($existing !== null) {
            return $existing;
        }
        if ($lockedWave->entrance_fee === null) {
            throw ValidationException::withMessages(['decision' => 'Atur uang pangkal gelombang (Pengaturan PPDB → tab Uang pangkal & SPP) sebelum meluluskan pendaftar.']);
        }
        $due = $lockedApplicant->result_announced_at->setTimezone(AppTimezone::name())->addMonthNoOverflow()->endOfDay();

        return $this->createBill($lockedWave, $lockedApplicant, $this->sppFor($lockedWave), $due, $actor);
    }

    private function sppFor(PpdbWave $wave): ?FeeType
    {
        return $wave->spp_fee_type_id !== null ? $this->selectSpp($wave->unit_id, $wave->spp_fee_type_id) : null;
    }

    /**
     * Batalkan tagihan daftar ulang yang belum dibayar dan tanpa uang masuk (ADR-067 butir 1).
     * Urutan kunci: wave → applicant → bill → order.
     */
    public function voidBill(PpdbEntranceBill $bill, string $reason, User $actor): PpdbEntranceBill
    {
        $owner = PpdbEntranceBill::query()->findOrFail($bill->id)->applicant()->firstOrFail();

        return DB::transaction(function () use ($bill, $owner, $reason, $actor): PpdbEntranceBill {
            $wave = PpdbWave::query()->whereKey($owner->ppdb_wave_id)->lockForUpdate()->firstOrFail();
            $applicant = PpdbApplicant::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $locked = PpdbEntranceBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            $orders = PaymentOrder::query()
                ->where('ppdb_entrance_bill_id', $locked->id)
                ->where('purpose', PaymentOrderPurpose::PpdbEntranceFee->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $this->authorize($wave, $actor);

            return $this->voidLockedBill($applicant, $locked, $orders, $reason, $actor);
        });
    }

    /**
     * Pratinjau selisih nominal sebelum menerbitkan ulang tagihan daftar ulang (ADR-067 butir 2).
     *
     * @return array{current_amount: int, current_lines: list<array{label: string, amount: int}>, new_amount: int, new_lines: list<array{label: string, amount: int}>, difference: int, due_at: string}
     */
    public function previewReissue(PpdbEntranceBill $bill, User $actor): array
    {
        $bill->loadMissing(['applicant.wave.academicYear']);
        $applicant = $bill->applicant;
        $wave = $applicant->wave;
        $this->authorize($wave, $actor);

        if ($wave->entrance_fee === null) {
            throw ValidationException::withMessages(['bill' => 'Atur uang pangkal gelombang terlebih dahulu.']);
        }

        return $this->buildReissuePreview($bill, $wave, $applicant);
    }

    /**
     * Hitung alasan mengapa tagihan daftar ulang tidak dapat dibatalkan (satu sumber kebenaran server & UI).
     */
    public function voidBlockedReason(PpdbApplicant $applicant, ?PpdbEntranceBill $bill, ?bool $hasActiveCash = null): ?string
    {
        if ($bill === null || $bill->isVoided()) {
            return 'Pendaftar tidak memiliki tagihan daftar ulang aktif.';
        }

        if ($applicant->status === PpdbApplicant::CONVERTED) {
            return 'Tagihan pendaftar yang sudah menjadi siswa tidak dapat dibatalkan.';
        }

        if ($bill->paid_at !== null || $bill->cash_entry_id !== null || $bill->payment_order_id !== null) {
            return 'Tagihan daftar ulang yang sudah dibayar tidak dapat dibatalkan.';
        }

        $activeCash = $hasActiveCash ?? CashEntry::query()
            ->whereIn('source_type', ['ppdb_entrance_fee', 'ppdb_first_month_spp'])
            ->where('source_id', $bill->id)
            ->whereNull('reverses_entry_id')
            ->whereNotExists(fn ($q) => $q->from('cash_entries as r')->whereColumn('r.reverses_entry_id', 'cash_entries.id'))
            ->exists();
        if ($activeCash) {
            return 'Tagihan memiliki entri kas aktif sehingga tidak dapat dibatalkan.';
        }

        $hasPaidOrder = $applicant->relationLoaded('paymentOrders')
            ? $applicant->paymentOrders->contains(static fn (PaymentOrder $o): bool => $o->purpose === PaymentOrderPurpose::PpdbEntranceFee
                && $o->ppdb_entrance_bill_id === $bill->id
                && $o->status === PaymentOrderStatus::Paid)
            : PaymentOrder::query()
                ->where('ppdb_entrance_bill_id', $bill->id)
                ->where('purpose', PaymentOrderPurpose::PpdbEntranceFee->value)
                ->where('status', PaymentOrderStatus::Paid->value)
                ->exists();
        if ($hasPaidOrder) {
            return 'Tagihan memiliki order pembayaran berstatus lunas sehingga tidak dapat dibatalkan.';
        }

        return null;
    }

    /**
     * Hitung alasan mengapa tagihan daftar ulang tidak dapat diterbitkan ulang (satu sumber kebenaran server & UI).
     */
    public function reissueBlockedReason(PpdbApplicant $applicant, ?PpdbEntranceBill $bill, ?bool $hasActiveCash = null): ?string
    {
        $voidReason = $this->voidBlockedReason($applicant, $bill, $hasActiveCash);
        if ($voidReason !== null) {
            return $voidReason;
        }

        $applicant->loadMissing('wave.academicYear');
        $wave = $applicant->wave;

        if ($wave->flow !== PpdbFlow::Staged || $applicant->decision !== 'passed' || $applicant->disqualified_at !== null) {
            return 'Tagihan hanya dapat diterbitkan ulang untuk pendaftar berstatus lulus dan aktif.';
        }

        if ($wave->hasAcademicYearStarted()) {
            return 'Tagihan tidak dapat diterbitkan ulang setelah tahun ajaran dimulai.';
        }

        if ($wave->entrance_fee === null) {
            return 'Atur uang pangkal gelombang terlebih dahulu.';
        }

        return null;
    }

    /**
     * Pratinjau nominal terbit ulang untuk UI tanpa melempar eksepsi saat belum memenuhi syarat.
     *
     * @return array{current_amount: int, new_amount: int, difference: int, due_at: string}|null
     */
    public function previewReissueSummary(PpdbApplicant $applicant, ?PpdbEntranceBill $bill): ?array
    {
        if ($bill === null || $this->reissueBlockedReason($applicant, $bill, false) !== null) {
            return null;
        }

        $applicant->loadMissing(['wave.academicYear']);
        $preview = $this->buildReissuePreview($bill, $applicant->wave, $applicant);

        return [
            'current_amount' => $preview['current_amount'],
            'new_amount' => $preview['new_amount'],
            'difference' => $preview['difference'],
            'due_at' => $preview['due_at'],
        ];
    }

    /**
     * @return array{current_amount: int, current_lines: list<array{label: string, amount: int}>, new_amount: int, new_lines: list<array{label: string, amount: int}>, difference: int, due_at: string}
     */
    private function buildReissuePreview(PpdbEntranceBill $bill, PpdbWave $wave, PpdbApplicant $applicant): array
    {
        $spp = $wave->spp_fee_type_id !== null
            ? $this->selectableSppTypes($wave->unit_id)->find($wave->spp_fee_type_id)
            : null;
        $payload = $this->resolveBillPayload($wave, $applicant, $spp);

        $previewLines = $payload['entrance_lines'] === null
            ? [['label' => 'Uang pangkal', 'amount' => $payload['entrance_amount']]]
            : array_map(static fn (array $line): array => ['label' => $line['name'], 'amount' => $line['amount']], $payload['entrance_lines']);

        if ($payload['spp_period'] !== null) {
            $previewLines[] = [
                'label' => 'SPP '.CarbonImmutable::parse($payload['spp_period'])->settings(['locale' => 'id'])->translatedFormat('F Y'),
                'amount' => $payload['spp_amount'],
            ];
        }

        return [
            'current_amount' => $bill->amount,
            'current_lines' => $bill->lines(),
            'new_amount' => $payload['amount'],
            'new_lines' => $previewLines,
            'difference' => $payload['amount'] - $bill->amount,
            'due_at' => $bill->due_at->toIso8601String(),
        ];
    }

    /**
     * Terbitkan ulang tagihan daftar ulang memakai pengaturan gelombang saat ini dan tenggat lama (ADR-067 butir 2).
     * Satu transaksi; pada gagal, tagihan lama tetap utuh. Idempoten bila dipanggil ulang pada tagihan yang sudah diganti.
     */
    public function reissueBill(PpdbEntranceBill $bill, string $reason, User $actor): PpdbEntranceBill
    {
        $owner = PpdbEntranceBill::query()->findOrFail($bill->id)->applicant()->firstOrFail();

        return DB::transaction(function () use ($bill, $owner, $reason, $actor): PpdbEntranceBill {
            $wave = PpdbWave::query()->whereKey($owner->ppdb_wave_id)->lockForUpdate()->firstOrFail();
            $applicant = PpdbApplicant::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $locked = PpdbEntranceBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            $orders = PaymentOrder::query()
                ->where('ppdb_entrance_bill_id', $locked->id)
                ->where('purpose', PaymentOrderPurpose::PpdbEntranceFee->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $this->authorize($wave, $actor);

            if ($locked->isVoided()) {
                $existingActive = $applicant->entranceBill()->first();
                if ($existingActive !== null) {
                    return $existingActive;
                }

                throw ValidationException::withMessages(['bill' => 'Tagihan daftar ulang ini sudah dibatalkan.']);
            }

            $blocked = $this->reissueBlockedReason($applicant, $locked);
            if ($blocked !== null) {
                throw ValidationException::withMessages(['bill' => $blocked]);
            }

            $this->voidLockedBill($applicant, $locked, $orders, $reason, $actor);

            return $this->createBill($wave, $applicant, $this->sppFor($wave), $locked->due_at, $actor);
        });
    }

    /**
     * Batalkan tagihan yang sudah dikunci (pemanggil wajib memegang kunci wave → applicant → bill → order dan izin).
     *
     * @param  Collection<int, PaymentOrder>  $orders
     */
    public function voidLockedBill(PpdbApplicant $applicant, PpdbEntranceBill $locked, Collection $orders, string $reason, User $actor): PpdbEntranceBill
    {
        $trimmed = trim($reason);
        if ($trimmed === '' || mb_strlen($trimmed) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi (maksimal 1000 karakter).']);
        }

        if ($locked->isVoided()) {
            return $locked;
        }

        $applicant->setRelation('paymentOrders', $orders);
        $blocked = $this->voidBlockedReason($applicant, $locked);
        if ($blocked !== null) {
            throw ValidationException::withMessages(['bill' => $blocked]);
        }

        foreach ($orders as $order) {
            if ($order->status === PaymentOrderStatus::Pending) {
                $order->forceFill(['status' => PaymentOrderStatus::Cancelled])->save();
                $this->audit->record(
                    'payment_order.cancelled',
                    $order,
                    ['status' => PaymentOrderStatus::Pending->value],
                    [
                        'status' => PaymentOrderStatus::Cancelled->value,
                        'reason' => $trimmed,
                        'ppdb_entrance_bill_id' => $locked->id,
                    ],
                    $actor->id,
                );
            }
        }

        $locked->forceFill([
            'voided_at' => CarbonImmutable::now(AppTimezone::name()),
            'voided_by' => $actor->id,
            'void_reason' => $trimmed,
        ])->save();

        $this->audit->record(
            'ppdb.entrance_bill_voided',
            $locked,
            null,
            $locked->only(['ppdb_applicant_id', 'amount', 'voided_at', 'voided_by', 'void_reason']),
            $actor->id,
        );

        return $locked;
    }

    /**
     * @return array{amount: int, entrance_amount: int, entrance_lines: list<array{name: string, amount: int}>|null, spp_fee_type_id: int|null, spp_amount: int, spp_period: string|null}
     */
    private function resolveBillPayload(PpdbWave $wave, PpdbApplicant $applicant, ?FeeType $spp): array
    {
        $wave->loadMissing('academicYear');
        $sppPeriod = $spp !== null ? $wave->academicYear->starts_on->toImmutable()->startOfMonth()->toDateString() : null;
        $sppAmount = $spp === null ? 0 : ($wave->spp_amount ?? $spp->default_amount);
        $entranceAmount = (match ($applicant->gender) {
            'L' => $wave->entrance_fee_male,
            'P' => $wave->entrance_fee_female,
            default => null,
        }) ?? $wave->entrance_fee;
        $lines = $wave->entrance_components[$applicant->gender === 'P' ? 'P' : 'L'] ?? null;
        if ($lines !== null) {
            $entranceAmount = array_sum(array_column($lines, 'amount'));
        }

        return [
            'amount' => (int) $entranceAmount + $sppAmount,
            'entrance_amount' => (int) $entranceAmount,
            'entrance_lines' => $lines,
            'spp_fee_type_id' => $spp?->id,
            'spp_amount' => $sppAmount,
            'spp_period' => $sppPeriod,
        ];
    }

    /** Rincian uang pangkal (ADR-059) dan SPP bulan pertama dibekukan ke tagihan saat terbit. */
    private function createBill(PpdbWave $wave, PpdbApplicant $applicant, ?FeeType $spp, CarbonImmutable $due, User $actor): PpdbEntranceBill
    {
        if ($applicant->entranceBill()->exists()) {
            throw ValidationException::withMessages(['bill' => 'Pendaftar sudah memiliki tagihan daftar ulang aktif.']);
        }

        $payload = $this->resolveBillPayload($wave, $applicant, $spp);
        $bill = PpdbEntranceBill::query()->create([
            'ppdb_applicant_id' => $applicant->id,
            ...$payload,
            'issued_at' => CarbonImmutable::now(AppTimezone::name()),
            'due_at' => $due,
        ]);
        $this->audit->record('ppdb.entrance_bill_issued', $bill, null, $bill->only(['ppdb_applicant_id', 'amount', 'entrance_amount', 'entrance_lines', 'spp_fee_type_id', 'spp_amount', 'spp_period', 'issued_at', 'due_at']), $actor->id);

        return $bill;
    }

    public function forApplicant(PpdbApplicant $applicant, User $actor): ?PpdbEntranceBill
    {
        $fresh = PpdbApplicant::query()->with('wave')->whereKey($applicant->id)->firstOrFail();
        app(PpdbPortalService::class)->assertCanAccessApplicant($fresh, $actor);
        if ($fresh->wave->flow !== PpdbFlow::Staged || ! $fresh->isResultAnnounced() || $fresh->decision !== 'passed' || $fresh->disqualified_at !== null) {
            return null;
        }

        return $fresh->entranceBill()->first()?->setRelation('applicant', $fresh);
    }

    /** @return array{id: int, amount: int, issued_at: string, due_at: string, paid_at: string|null, overdue: bool, lines: list<array{label: string, amount: int}>, late_reregistration: bool, final_deadline_passed: bool}|null */
    public function summaryForApplicant(PpdbApplicant $applicant, User $actor): ?array
    {
        $bill = $this->forApplicant($applicant, $actor);

        if ($bill === null) {
            return null;
        }
        $wave = $bill->applicant->wave;
        $pastFinalDate = app(PpdbReregistrationPolicy::class)->pastFinalDate($wave, CarbonImmutable::now(PpdbInterviewCalendar::TIMEZONE));

        return [
            'id' => $bill->id, 'amount' => $bill->amount, 'lines' => $bill->lines(), 'issued_at' => $bill->issued_at->toIso8601String(),
            'late_reregistration' => $bill->isOverdue() && $wave->reregistration_final_on !== null,
            'final_deadline_passed' => ! $bill->isPaid() && $pastFinalDate,
            'due_at' => $bill->due_at->toIso8601String(), 'paid_at' => $bill->paid_at?->toIso8601String(), 'overdue' => $bill->isOverdue(),
        ];
    }

    /** @return Builder<FeeType> */
    public function selectableSppTypes(int $unitId): Builder
    {
        return FeeType::query()->where('unit_id', $unitId)->where('is_active', true)
            ->whereRaw('LOWER(category) = ?', [FeeType::CATEGORY_SPP])
            ->where('default_amount', '>', 0);
    }

    private function selectSpp(int $unitId, int $feeTypeId): FeeType
    {
        return $this->selectableSppTypes($unitId)->lockForUpdate()->find($feeTypeId)
            ?? throw ValidationException::withMessages(['spp_fee_type_id' => 'Pilih jenis SPP aktif dengan tarif positif dari unit gelombang.']);
    }

    private function authorize(PpdbWave $wave, User $actor): void
    {
        if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $wave->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak mengelola tagihan uang pangkal di unit ini.');
        }
    }
}
