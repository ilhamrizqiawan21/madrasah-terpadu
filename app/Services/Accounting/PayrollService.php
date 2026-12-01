<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\CashAccount;
use App\Models\PayrollSlip;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Academic\TeachingLoadService;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penggajian (ADR-030 §7): draf slip per pegawai per bulan → bayar satuan/massal (entri keluar
 * pos sistem "Gaji & Honor Pegawai" dengan sumber dana pilihan) → batal = entri pembalik.
 * Satu pegawai hanya boleh punya satu slip aktif (draf/dibayar) per bulan.
 */
final class PayrollService
{
    public const string SOURCE = 'payroll';

    public function __construct(
        private readonly CashLedgerService $ledger,
        private readonly AuditLogger $audit,
        private readonly AttendanceDeductionCalculator $deductions,
        private readonly TeachingLoadService $loads,
    ) {}

    public function expenseAccount(int $unitId): CashAccount
    {
        return $this->ledger->systemAccount($unitId, CashAccount::SYSTEM_PAYROLL, 'Gaji & Honor Pegawai', CashAccount::OUT);
    }

    /**
     * @param  array<string, int|string|null>  $components
     */
    public function saveDraft(StaffProfile $staff, CarbonImmutable $period, array $components, User $actor, ?PayrollSlip $slip = null): PayrollSlip
    {
        if ($staff->unit_id === null) {
            throw ValidationException::withMessages(['staff_profile_id' => 'Pegawai ini belum punya unit. Lengkapi di Guru & Staf.']);
        }

        return DB::transaction(function () use ($staff, $period, $components, $actor, $slip): PayrollSlip {
            StaffProfile::query()->whereKey($staff->id)->lockForUpdate()->first();
            if ($slip !== null) {
                $slip = PayrollSlip::query()->whereKey($slip->id)->lockForUpdate()->firstOrFail();
                if ($slip->status !== PayrollSlip::DRAFT) {
                    throw ValidationException::withMessages(['base_salary' => 'Slip yang sudah dibayar tidak bisa diubah. Batalkan dulu bila ada kesalahan.']);
                }
            } elseif ($this->activeSlipExists($staff->id, $period)) {
                throw ValidationException::withMessages(['staff_profile_id' => 'Pegawai ini sudah punya slip untuk bulan '.$period->translatedFormat('F Y').'.']);
            }

            $attrs = [
                'base_salary' => (int) ($components['base_salary'] ?? 0), 'allowance' => (int) ($components['allowance'] ?? 0),
                'teaching_hours' => (int) ($components['teaching_hours'] ?? 0), 'hourly_rate' => (int) ($components['hourly_rate'] ?? 0),
                'bonus' => (int) ($components['bonus'] ?? 0), 'attendance_deduction' => (int) ($components['attendance_deduction'] ?? 0),
                'loan_deduction' => (int) ($components['loan_deduction'] ?? 0), 'other_deduction' => (int) ($components['other_deduction'] ?? 0),
                'notes' => self::clean(isset($components['notes']) ? (string) $components['notes'] : null),
            ];
            $probe = new PayrollSlip($attrs);
            if ($probe->net() < 0) {
                throw ValidationException::withMessages(['other_deduction' => 'Total potongan melebihi pendapatan kotor '.Money::format($probe->gross()).'.']);
            }

            if ($slip === null) {
                $slip = PayrollSlip::query()->create([
                    ...$attrs, 'unit_id' => $staff->unit_id, 'staff_profile_id' => $staff->id, 'period' => $period->toDateString(),
                    'status' => PayrollSlip::DRAFT, 'recorded_by' => $actor->id,
                ]);
            } else {
                $slip->update($attrs);
            }
            $this->audit->record('payroll.draft_saved', $slip, null, ['net' => $slip->net()], $actor->id);

            return $slip;
        });
    }

    /**
     * Membuat draf untuk semua pegawai aktif unit yang belum punya slip bulan ini. Komponen tetap
     * diambil dari profil pegawai; jumlah JP = JP/minggu dari jadwal mengajar (honor = JP/minggu × tarif),
     * atau dari slip bulan sebelumnya bila pegawai tidak punya beban mengajar; bonus dan potongan nol.
     */
    public function generateDrafts(int $unitId, CarbonImmutable $period, User $actor): int
    {
        $staff = StaffProfile::query()->with('unit')->where('unit_id', $unitId)->whereHas('user', fn ($q) => $q->where('is_active', true))->get();
        $previous = PayrollSlip::query()->whereIn('staff_profile_id', $staff->pluck('id'))
            ->whereDate('period', $period->subMonthNoOverflow()->toDateString())->where('status', '!=', PayrollSlip::CANCELLED)
            ->pluck('teaching_hours', 'staff_profile_id');

        $weekly = $this->loads->weeklyHours($unitId, $period);
        $created = 0;
        foreach ($staff as $s) {
            if ($this->activeSlipExists($s->id, $period)) {
                continue;
            }
            $deduction = $s->unit !== null ? $this->deductions->forMonth($s->user_id, $s->unit, $period) : ['total' => 0, 'note' => ''];
            $this->saveDraft($s, $period, [
                'base_salary' => $s->base_salary, 'allowance' => $s->allowance, 'hourly_rate' => $s->hourly_rate,
                'teaching_hours' => (int) ($weekly[$s->user_id] ?? $previous[$s->id] ?? 0),
                'attendance_deduction' => $deduction['total'],
                'notes' => $deduction['note'] !== '' ? $deduction['note'] : null,
            ], $actor);
            $created++;
        }

        return $created;
    }

    /**
     * Perbarui Jumlah JP semua draf bulan ini dari jadwal mengajar (JP/minggu). Slip terbayar tidak diubah;
     * pegawai tanpa beban mengajar dibiarkan.
     */
    public function refreshTeachingHours(int $unitId, CarbonImmutable $period, User $actor): int
    {
        $weekly = $this->loads->weeklyHours($unitId, $period);
        $updated = 0;
        $drafts = PayrollSlip::query()->with('staff')->where('unit_id', $unitId)->whereDate('period', $period->toDateString())
            ->where('status', PayrollSlip::DRAFT)->get();
        foreach ($drafts as $slip) {
            $hours = $weekly[$slip->staff->user_id] ?? null;
            if ($hours === null || $hours === $slip->teaching_hours) {
                continue;
            }
            $this->saveDraft($slip->staff, $slip->period, [...$slip->only(['base_salary', 'allowance', 'hourly_rate', 'bonus', 'attendance_deduction', 'loan_deduction', 'other_deduction', 'notes']), 'teaching_hours' => $hours], $actor, $slip);
            $updated++;
        }

        return $updated;
    }

    public function deleteDraft(PayrollSlip $slip, User $actor): void
    {
        DB::transaction(function () use ($slip, $actor): void {
            $locked = PayrollSlip::query()->whereKey($slip->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PayrollSlip::DRAFT) {
                throw ValidationException::withMessages(['slip' => 'Hanya draf yang bisa dihapus.']);
            }
            $this->audit->record('payroll.draft_deleted', $locked, ['net' => $locked->net()], null, $actor->id);
            $locked->delete();
        });
    }

    /**
     * Membayar beberapa draf sekaligus dari satu sumber dana. Semua atau tidak sama sekali.
     *
     * @param  list<int>  $slipIds
     */
    public function pay(array $slipIds, int $fundingAccountId, string $cashBox, string $paidDate, User $actor): int
    {
        return DB::transaction(function () use ($slipIds, $fundingAccountId, $cashBox, $paidDate, $actor): int {
            $slips = PayrollSlip::query()->with('staff.user')->whereIn('id', $slipIds)->orderBy('id')->lockForUpdate()->get();
            if ($slips->isEmpty() || $slips->count() !== count(array_unique($slipIds))) {
                throw ValidationException::withMessages(['slip_ids' => 'Pilih slip yang akan dibayar.']);
            }

            $total = 0;
            foreach ($slips as $slip) {
                if ($slip->status !== PayrollSlip::DRAFT) {
                    throw ValidationException::withMessages(['slip_ids' => "Slip {$slip->staff->user->name} sudah dibayar atau dibatalkan."]);
                }
                if ($slip->net() <= 0) {
                    throw ValidationException::withMessages(['slip_ids' => "Gaji bersih {$slip->staff->user->name} nol, tidak ada yang dibayar."]);
                }
                if ($paidDate < $slip->period->toDateString()) {
                    throw ValidationException::withMessages(['paid_date' => 'Tanggal bayar tidak boleh sebelum bulan gajinya.']);
                }

                $entry = $this->ledger->record([
                    'unit_id' => $slip->unit_id, 'entry_date' => $paidDate,
                    'cash_account_id' => $this->expenseAccount($slip->unit_id)->id, 'funding_account_id' => $fundingAccountId,
                    'amount' => $slip->net(), 'cash_box' => $cashBox, 'reference_no' => $slip->number(),
                    'counterparty' => $slip->staff->user->name,
                    'description' => 'Gaji '.$slip->period->translatedFormat('F Y').' · '.$slip->staff->user->name,
                    'source_type' => self::SOURCE,
                ], $actor);

                $slip->update(['status' => PayrollSlip::PAID, 'paid_date' => $entry->entry_date->toDateString(), 'cash_box' => $cashBox, 'cash_entry_id' => $entry->id]);
                $total += $slip->net();
            }
            $this->audit->record('payroll.paid', 'payroll_slips', null, ['count' => $slips->count(), 'total' => $total], $actor->id);

            return $total;
        });
    }

    public function cancel(PayrollSlip $slip, string $reason, User $actor): void
    {
        DB::transaction(function () use ($slip, $reason, $actor): void {
            $locked = PayrollSlip::query()->with('cashEntry')->whereKey($slip->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PayrollSlip::PAID || $locked->cashEntry === null) {
                throw ValidationException::withMessages(['reason' => 'Hanya slip yang sudah dibayar yang bisa dibatalkan.']);
            }

            $this->ledger->reverse($locked->cashEntry, $reason, $actor);
            $locked->update(['status' => PayrollSlip::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => mb_substr(trim($reason), 0, 255)]);
            $this->audit->record('payroll.cancelled', $locked, null, ['reason' => $reason], $actor->id);
        });
    }

    private function activeSlipExists(int $staffId, CarbonImmutable $period): bool
    {
        return PayrollSlip::query()->where('staff_profile_id', $staffId)->whereDate('period', $period->toDateString())
            ->where('status', '!=', PayrollSlip::CANCELLED)->exists();
    }

    private static function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
