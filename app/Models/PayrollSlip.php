<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Slip gaji satu pegawai untuk satu bulan (ADR-030 §7). Draf boleh diubah/dihapus; slip dibayar
 * hanya bisa dibatalkan (entri pembalik di Buku Kas Umum), lalu dibuat slip baru bila perlu.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $staff_profile_id
 * @property CarbonImmutable $period tanggal 1 bulan gaji
 * @property int $base_salary
 * @property int $allowance
 * @property int $teaching_hours
 * @property string|null $teaching_hours_source
 * @property int $hourly_rate
 * @property int $bonus
 * @property int $attendance_deduction
 * @property int $loan_deduction
 * @property int $other_deduction
 * @property string|null $notes
 * @property string $status draft|paid|cancelled
 * @property CarbonImmutable|null $paid_date
 * @property string|null $cash_box
 * @property int|null $cash_entry_id
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int $recorded_by
 * @property-read StaffProfile $staff
 * @property-read Unit $unit
 * @property-read CashEntry|null $cashEntry
 */
#[Fillable([
    'unit_id', 'staff_profile_id', 'period', 'base_salary', 'allowance', 'teaching_hours', 'teaching_hours_source', 'hourly_rate', 'bonus',
    'attendance_deduction', 'loan_deduction', 'other_deduction', 'notes', 'status', 'paid_date', 'cash_box',
    'cash_entry_id', 'cancelled_at', 'cancel_reason', 'recorded_by',
])]
class PayrollSlip extends Model
{
    public const string DRAFT = 'draft';

    public const string PAID = 'paid';

    public const string CANCELLED = 'cancelled';

    /** Asal Jumlah JP: jadwal mengajar, salinan slip bulan lalu, atau diketik bendahara. */
    public const string HOURS_SCHEDULE = 'schedule';

    public const string HOURS_PREVIOUS = 'previous';

    public const string HOURS_MANUAL = 'manual';

    /** JP yang benar-benar diajar bulan itu, dari presensi per JP (ADR-074). */
    public const string HOURS_PRESENCE = 'presence';

    /** Komponen yang diisi bendahara, urut tampilan. */
    public const array EARNINGS = ['base_salary' => 'Gaji pokok', 'allowance' => 'Tunjangan', 'bonus' => 'Bonus / insentif'];

    public const array DEDUCTIONS = ['attendance_deduction' => 'Potongan absensi', 'loan_deduction' => 'Potongan kasbon', 'other_deduction' => 'Potongan lain'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period' => 'immutable_date', 'paid_date' => 'immutable_date', 'cancelled_at' => 'immutable_datetime',
            'base_salary' => 'integer', 'allowance' => 'integer', 'teaching_hours' => 'integer', 'hourly_rate' => 'integer',
            'bonus' => 'integer', 'attendance_deduction' => 'integer', 'loan_deduction' => 'integer', 'other_deduction' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StaffProfile, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'staff_profile_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<CashEntry, $this>
     */
    public function cashEntry(): BelongsTo
    {
        return $this->belongsTo(CashEntry::class);
    }

    /**
     * @return HasMany<PayrollSlipAllowance, $this>
     */
    public function allowanceLines(): HasMany
    {
        return $this->hasMany(PayrollSlipAllowance::class)->orderBy('id');
    }

    public function teachingPay(): int
    {
        return $this->teaching_hours * $this->hourly_rate;
    }

    public function gross(): int
    {
        return $this->base_salary + $this->allowance + $this->teachingPay() + $this->bonus;
    }

    public function deductions(): int
    {
        return $this->attendance_deduction + $this->loan_deduction + $this->other_deduction;
    }

    public function net(): int
    {
        return $this->gross() - $this->deductions();
    }

    public function number(): string
    {
        return sprintf('SLIP/%s/%05d', $this->period->format('Ym'), $this->id);
    }
}
