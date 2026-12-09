<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Enums\SettingKey;
use App\Models\CashAccount;
use App\Models\PayrollSlip;
use App\Models\PayrollSlipAllowance;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Academic\TeachingLoadService;
use App\Services\Academic\TeachingSessionService;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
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
        private readonly AllowanceService $allowances,
        private readonly TeachingSessionService $sessions,
        private readonly SettingsRepository $settings,
        private readonly JpRateService $rates,
    ) {}

    /**
     * JP yang dihitung honor pada dasar presensi. JP terjadwal yang sudah lewat otomatis dicatat hadir
     * lebih dulu (ADR-077), jadi hanya JP yang tidak diajar yang perlu dikoreksi admin.
     *
     * @return array<int, int>
     */
    private function presenceCounts(CarbonImmutable $period): array
    {
        $this->sessions->autoRecord($period);

        return $this->sessions->taughtCounts($period);
    }

    /** Dasar honor JP: `schedule` (JP/minggu dari jadwal, ADR-044) atau `presence` (JP yang benar-benar diajar, ADR-074). */
    public function honorBasis(): string
    {
        return $this->settings->get(SettingKey::PayrollHonorBasis, 'schedule') === 'presence' ? 'presence' : 'schedule';
    }

    public function expenseAccount(int $unitId): CashAccount
    {
        return $this->ledger->systemAccount($unitId, CashAccount::SYSTEM_PAYROLL, 'Gaji & Honor Pegawai', CashAccount::OUT);
    }

    /**
     * `allowance_lines` (opsional) mengganti rincian tunjangan slip; tanpa kunci itu rincian lama dipertahankan.
     *
     * @param  array<string, mixed>  $components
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
                'teaching_hours_source' => self::hoursSource($components, $slip),
                'bonus' => (int) ($components['bonus'] ?? 0), 'attendance_deduction' => (int) ($components['attendance_deduction'] ?? 0),
                'loan_deduction' => (int) ($components['loan_deduction'] ?? 0), 'other_deduction' => (int) ($components['other_deduction'] ?? 0),
                'notes' => self::clean(isset($components['notes']) ? (string) $components['notes'] : null),
            ];
            $lines = $this->allowanceLinesFor($components, $slip);
            if ($attrs['allowance'] < array_sum(array_column($lines, 'amount'))) {
                throw ValidationException::withMessages(['allowance' => 'Tunjangan tidak boleh kurang dari jumlah rincian tunjangan ('.Money::format((int) array_sum(array_column($lines, 'amount'))).').']);
            }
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
            if (array_key_exists('allowance_lines', $components)) {
                $slip->allowanceLines()->delete();
                foreach ($lines as $line) {
                    PayrollSlipAllowance::query()->create(['payroll_slip_id' => $slip->id, ...$line]);
                }
            }
            $this->audit->record('payroll.draft_saved', $slip, null, ['net' => $slip->net()], $actor->id);

            return $slip;
        });
    }

    /**
     * Membuat draf untuk semua pegawai aktif unit yang belum punya slip bulan ini. Komponen tetap
     * diambil dari profil pegawai; bonus dan potongan nol. Jumlah JP (honor = JP/minggu × tarif):
     * - guru di jadwal mengajar (semua unit) → JP/minggu dari jadwal;
     * - JP bulan lalu berasal dari jadwal tetapi kini tidak ada di jadwal → 0 (tidak dibayar JP lama);
     * - selain itu (JP diisi manual) → disalin dari slip bulan lalu.
     */
    public function generateDrafts(int $unitId, CarbonImmutable $period, User $actor): int
    {
        $staff = StaffProfile::query()->with('unit')->where('unit_id', $unitId)->whereHas('user', fn ($q) => $q->where('is_active', true))->get();
        $previous = PayrollSlip::query()->whereIn('staff_profile_id', $staff->pluck('id'))
            ->whereDate('period', $period->subMonthNoOverflow()->toDateString())->where('status', '!=', PayrollSlip::CANCELLED)
            ->get(['staff_profile_id', 'teaching_hours', 'teaching_hours_source'])->keyBy('staff_profile_id');

        $presence = $this->honorBasis() === 'presence' ? $this->presenceCounts($period) : null;
        $weekly = $this->loads->weeklyHours($period);
        $lineMap = $this->allowances->forMonthMany($staff, $period);
        $rateMap = $this->rates->effectiveRates($staff);
        $created = 0;
        foreach ($staff as $s) {
            if ($this->activeSlipExists($s->id, $period)) {
                continue;
            }
            $last = $previous->get($s->id);
            [$hours, $source] = match (true) {
                $presence !== null => [$presence[$s->user_id] ?? 0, PayrollSlip::HOURS_PRESENCE],
                isset($weekly[$s->user_id]) => [$weekly[$s->user_id], PayrollSlip::HOURS_SCHEDULE],
                $last?->teaching_hours_source === PayrollSlip::HOURS_SCHEDULE => [0, PayrollSlip::HOURS_SCHEDULE],
                $last !== null && $last->teaching_hours > 0 => [$last->teaching_hours, PayrollSlip::HOURS_PREVIOUS],
                default => [0, null],
            };
            $lines = $lineMap[$s->id] ?? [];
            $deduction = $s->unit !== null ? $this->deductions->forMonth($s->user_id, $s->unit, $period) : ['total' => 0, 'note' => ''];
            $this->saveDraft($s, $period, [
                'base_salary' => $s->base_salary, 'allowance' => $s->allowance + (int) array_sum(array_column($lines, 'amount')),
                'allowance_lines' => $lines, 'hourly_rate' => $rateMap[$s->id] ?? $s->hourly_rate,
                'teaching_hours' => $hours, 'teaching_hours_source' => $source,
                'attendance_deduction' => $deduction['total'],
                'notes' => $deduction['note'] !== '' ? $deduction['note'] : null,
            ], $actor);
            $created++;
        }

        return $created;
    }

    /**
     * Perbarui Jumlah JP semua draf bulan ini dari jadwal mengajar (JP/minggu, semua unit). Slip
     * terbayar tidak diubah. Draf yang JP-nya dari jadwal tetapi gurunya kini tidak ada di jadwal
     * menjadi 0; draf berisi JP manual milik pegawai tanpa beban mengajar dibiarkan.
     */
    public function refreshTeachingHours(int $unitId, CarbonImmutable $period, User $actor): int
    {
        $presence = $this->honorBasis() === 'presence' ? $this->presenceCounts($period) : null;
        $weekly = $this->loads->weeklyHours($period);
        $updated = 0;
        $drafts = PayrollSlip::query()->with('staff')->where('unit_id', $unitId)->whereDate('period', $period->toDateString())
            ->where('status', PayrollSlip::DRAFT)->get();
        foreach ($drafts as $slip) {
            $source = $presence !== null ? PayrollSlip::HOURS_PRESENCE : PayrollSlip::HOURS_SCHEDULE;
            $hours = $presence !== null
                ? ($presence[$slip->staff->user_id] ?? 0)
                : ($weekly[$slip->staff->user_id] ?? ($slip->teaching_hours_source === PayrollSlip::HOURS_SCHEDULE ? 0 : null));
            if ($hours === null || ($hours === $slip->teaching_hours && $slip->teaching_hours_source === $source)) {
                continue;
            }
            $this->saveDraft($slip->staff, $slip->period, [
                ...$slip->only(['base_salary', 'allowance', 'hourly_rate', 'bonus', 'attendance_deduction', 'loan_deduction', 'other_deduction', 'notes']),
                'teaching_hours' => $hours, 'teaching_hours_source' => $source,
            ], $actor, $slip);
            $updated++;
        }

        return $updated;
    }

    /**
     * Hitung ulang rincian tunjangan semua draf bulan ini dari master (tunjangan tetap profil dan
     * selisih manual tetap dipertahankan). Slip terbayar tidak diubah.
     */
    public function refreshAllowances(int $unitId, CarbonImmutable $period, User $actor): int
    {
        $drafts = PayrollSlip::query()->with(['staff', 'allowanceLines'])->where('unit_id', $unitId)->whereDate('period', $period->toDateString())
            ->where('status', PayrollSlip::DRAFT)->get();
        $lineMap = $this->allowances->forMonthMany($drafts->map(fn (PayrollSlip $p): StaffProfile => $p->staff)->values(), $period);
        $updated = 0;
        foreach ($drafts as $slip) {
            $new = $lineMap[$slip->staff_profile_id] ?? [];
            $old = $slip->allowanceLines->map(fn (PayrollSlipAllowance $l): array => ['allowance_type_id' => $l->allowance_type_id, 'name' => $l->name, 'amount' => $l->amount])->all();
            if ($new === $old) {
                continue;
            }
            $fixed = max(0, $slip->allowance - (int) array_sum(array_column($old, 'amount')));
            $this->saveDraft($slip->staff, $slip->period, [
                ...$slip->only(['base_salary', 'bonus', 'attendance_deduction', 'loan_deduction', 'other_deduction', 'notes', 'teaching_hours', 'hourly_rate']),
                'teaching_hours_source' => $slip->teaching_hours_source,
                'allowance' => $fixed + (int) array_sum(array_column($new, 'amount')), 'allowance_lines' => $new,
            ], $actor, $slip);
            $updated++;
        }

        return $updated;
    }

    /**
     * Jumlah JP bawaan tiap guru (id pengguna) menurut dasar honor aktif: presensi per JP atau jadwal (JP/minggu).
     *
     * @return array<int, array{hours: int, source: string}>
     */
    public function defaultHours(CarbonImmutable $period): array
    {
        if ($this->honorBasis() === 'presence') {
            return collect($this->presenceCounts($period))
                ->map(fn (int $hours): array => ['hours' => $hours, 'source' => PayrollSlip::HOURS_PRESENCE])->all();
        }

        return collect($this->loads->weeklyHours($period))
            ->map(fn (int $hours): array => ['hours' => $hours, 'source' => PayrollSlip::HOURS_SCHEDULE])->all();
    }

    /** Total JP yang tercatat mengajar bulan ini (dasar honor presensi). */
    public function presenceRecorded(CarbonImmutable $period): int
    {
        return (int) array_sum($this->presenceCounts($period));
    }

    /**
     * Id draf yang isinya berbeda dari data terkini: rincian tunjangan tidak sama dengan master, atau
     * JP (bersumber jadwal/presensi) tidak sama dengan dasar honor aktif.
     *
     * @return list<int>
     */
    public function staleDraftIds(int $unitId, CarbonImmutable $period): array
    {
        $drafts = PayrollSlip::query()->with(['staff', 'allowanceLines'])->where('unit_id', $unitId)->whereDate('period', $period->toDateString())
            ->where('status', PayrollSlip::DRAFT)->get();
        $lineMap = $this->allowances->forMonthMany($drafts->map(fn (PayrollSlip $p): StaffProfile => $p->staff)->values(), $period);
        $hours = $this->defaultHours($period);
        $effective = $this->rates->effectiveRates($drafts->map(fn (PayrollSlip $p): StaffProfile => $p->staff)->values());
        $basis = $this->honorBasis() === 'presence' ? PayrollSlip::HOURS_PRESENCE : PayrollSlip::HOURS_SCHEDULE;
        $stale = [];
        foreach ($drafts as $slip) {
            $old = $slip->allowanceLines->map(fn (PayrollSlipAllowance $l): array => ['allowance_type_id' => $l->allowance_type_id, 'name' => $l->name, 'amount' => $l->amount])->all();
            $known = $hours[$slip->staff->user_id]['hours'] ?? null;
            $target = $basis === PayrollSlip::HOURS_PRESENCE
                ? ($known ?? 0)
                : ($known ?? ($slip->teaching_hours_source === PayrollSlip::HOURS_SCHEDULE ? 0 : null));
            $hoursStale = $target !== null && ! ($target === $slip->teaching_hours && $slip->teaching_hours_source === $basis);
            $rateStale = $slip->hourly_rate === 0 && ($effective[$slip->staff_profile_id] ?? 0) > 0;
            if (($lineMap[$slip->staff_profile_id] ?? []) !== $old || $hoursStale || $rateStale) {
                $stale[] = $slip->id;
            }
        }

        return $stale;
    }

    /**
     * "Siapkan gaji bulan ini": buat draf yang belum ada, perbarui JP semua draf, lalu tunjangan.
     *
     * @return array{created: int, hours: int, allowances: int, rates: int}
     */
    public function prepare(int $unitId, CarbonImmutable $period, User $actor): array
    {
        return [
            'created' => $this->generateDrafts($unitId, $period, $actor),
            'hours' => $this->refreshTeachingHours($unitId, $period, $actor),
            'allowances' => $this->refreshAllowances($unitId, $period, $actor),
            'rates' => $this->refreshRates($unitId, $period, $actor),
        ];
    }

    /**
     * Isi tarif per JP draf dengan tarif yang berlaku (profil pegawai, lalu master menurut unit dan status).
     * Draf yang tarifnya sudah terisi tidak diubah, kecuali pegawainya ada di $forceStaffIds.
     *
     * @param  list<int>  $forceStaffIds
     */
    public function refreshRates(int $unitId, CarbonImmutable $period, User $actor, array $forceStaffIds = []): int
    {
        $drafts = PayrollSlip::query()->with('staff')->where('unit_id', $unitId)->whereDate('period', $period->toDateString())
            ->where('status', PayrollSlip::DRAFT)->get();
        $effective = $this->rates->effectiveRates($drafts->map(fn (PayrollSlip $p): StaffProfile => $p->staff)->values());
        $updated = 0;
        foreach ($drafts as $slip) {
            $rate = $effective[$slip->staff_profile_id] ?? 0;
            if ($rate === $slip->hourly_rate || ($slip->hourly_rate > 0 && ! in_array($slip->staff_profile_id, $forceStaffIds, true))) {
                continue;
            }
            $this->saveDraft($slip->staff, $slip->period, [
                ...$slip->only(['base_salary', 'allowance', 'teaching_hours', 'bonus', 'attendance_deduction', 'loan_deduction', 'other_deduction', 'notes']),
                'teaching_hours_source' => $slip->teaching_hours_source, 'hourly_rate' => $rate,
            ], $actor, $slip);
            $updated++;
        }

        return $updated;
    }

    /**
     * Menyegarkan draf bulan ini di semua unit setelah master tunjangan atau tarif berubah (ADR-077).
     *
     * @param  list<int>  $forceRateStaffIds
     */
    public function syncCurrentMonthDrafts(User $actor, array $forceRateStaffIds = []): void
    {
        $period = CarbonImmutable::now(AppTimezone::name())->startOfMonth()->startOfDay();
        $unitIds = PayrollSlip::query()->whereDate('period', $period->toDateString())->where('status', PayrollSlip::DRAFT)->distinct()->pluck('unit_id');
        foreach ($unitIds as $unitId) {
            $this->refreshAllowances((int) $unitId, $period, $actor);
            $this->refreshRates((int) $unitId, $period, $actor, $forceRateStaffIds);
        }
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
    public function pay(array $slipIds, int $fundingAccountId, int $cashBoxId, string $paidDate, User $actor): int
    {
        return DB::transaction(function () use ($slipIds, $fundingAccountId, $cashBoxId, $paidDate, $actor): int {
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
                    'amount' => $slip->net(), 'cash_box_id' => $cashBoxId, 'reference_no' => $slip->number(),
                    'counterparty' => $slip->staff->user->name,
                    'description' => 'Gaji '.$slip->period->translatedFormat('F Y').' · '.$slip->staff->user->name,
                    'source_type' => self::SOURCE,
                ], $actor);

                $slip->update(['status' => PayrollSlip::PAID, 'paid_date' => $entry->entry_date->toDateString(), 'cash_box' => $entry->cash_box, 'cash_entry_id' => $entry->id]);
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

    /**
     * @param  array<string, mixed>  $components
     * @return list<array{allowance_type_id: int|null, name: string, amount: int}>
     */
    private function allowanceLinesFor(array $components, ?PayrollSlip $slip): array
    {
        $lines = [];
        if (array_key_exists('allowance_lines', $components) && is_array($components['allowance_lines'])) {
            foreach ($components['allowance_lines'] as $line) {
                $lines[] = [
                    'allowance_type_id' => isset($line['allowance_type_id']) ? (int) $line['allowance_type_id'] : null,
                    'name' => (string) $line['name'], 'amount' => (int) $line['amount'],
                ];
            }

            return $lines;
        }
        if ($slip !== null) {
            foreach ($slip->allowanceLines as $l) {
                $lines[] = ['allowance_type_id' => $l->allowance_type_id, 'name' => $l->name, 'amount' => $l->amount];
            }
        }

        return $lines;
    }

    private function activeSlipExists(int $staffId, CarbonImmutable $period): bool
    {
        return PayrollSlip::query()->where('staff_profile_id', $staffId)->whereDate('period', $period->toDateString())
            ->where('status', '!=', PayrollSlip::CANCELLED)->exists();
    }

    /**
     * Asal Jumlah JP: sumber yang dikirim pemanggil (draf otomatis), selain itu tetap seperti
     * slip lama bila JP tidak berubah, atau `manual` bila bendahara mengubah/mengisi JP sendiri.
     *
     * @param  array<string, mixed>  $components
     */
    private static function hoursSource(array $components, ?PayrollSlip $slip): ?string
    {
        if (array_key_exists('teaching_hours_source', $components)) {
            $source = $components['teaching_hours_source'];

            return is_string($source) ? $source : null;
        }
        $hours = (int) ($components['teaching_hours'] ?? 0);
        if ($slip !== null && $slip->teaching_hours === $hours) {
            return $slip->teaching_hours_source;
        }

        return $hours > 0 ? PayrollSlip::HOURS_MANUAL : null;
    }

    private static function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
