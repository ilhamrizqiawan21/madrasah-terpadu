<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\PayrollSlip;
use App\Models\StaffAttendance;
use App\Models\StaffAttendancePenalty;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Features\FeatureFlags;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->treasurer);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->month = now('Asia/Makassar')->format('Y-m');
    $this->today = now('Asia/Makassar')->toDateString();
    $staff = fn (string $name, int $base) => StaffProfile::query()->create([
        'user_id' => User::factory()->create(['name' => $name, 'is_active' => true])->id, 'unit_id' => $this->unit->id,
        'position' => 'Guru', 'base_salary' => $base, 'allowance' => 200_000, 'hourly_rate' => 25_000,
    ]);
    $this->ani = $staff('Ani', 1_500_000);
    $this->budi = $staff('Budi', 1_000_000);
    $this->fund = CashAccount::query()->create(['unit_id' => $this->unit->id, 'name' => 'SPP', 'direction' => 'in', 'is_active' => true]);
    $this->bankBoxId = app(CashBoxService::class)->defaultFor($this->unit->id, 'bank')->id;
    $this->cashBoxId = app(CashBoxService::class)->defaultFor($this->unit->id, 'cash')->id;
    $this->actingAs($this->treasurer)->post(route('admin.external-income.store'), [
        'cash_account_id' => $this->fund->id, 'counterparty' => 'Kas', 'cash_box_id' => $this->bankBoxId,
        'amount' => 5_000_000, 'entry_date' => $this->today, 'description' => 'Saldo',
    ])->assertSessionHasNoErrors();
});

test('draf massal dari data pegawai, ubah komponen, bayar massal ke Buku Kas Umum', function (): void {
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => $this->month])->assertSessionHasNoErrors();
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => $this->month]);
    expect(PayrollSlip::query()->count())->toBe(2);

    $ani = PayrollSlip::query()->where('staff_profile_id', $this->ani->id)->sole();
    $budi = PayrollSlip::query()->where('staff_profile_id', $this->budi->id)->sole();
    $this->actingAs($this->treasurer)->put(route('admin.payroll.update', $ani), [
        'base_salary' => 1_500_000, 'allowance' => 200_000, 'teaching_hours' => 20, 'hourly_rate' => 25_000,
        'bonus' => 100_000, 'attendance_deduction' => 50_000, 'loan_deduction' => 250_000, 'other_deduction' => 0,
    ])->assertSessionHasNoErrors();
    expect($ani->fresh()->net())->toBe(2_000_000);

    // Potongan melebihi pendapatan ditolak; slip kedua untuk bulan yang sama ditolak.
    $this->actingAs($this->treasurer)->put(route('admin.payroll.update', $budi), [
        'base_salary' => 100, 'allowance' => 0, 'teaching_hours' => 0, 'hourly_rate' => 0, 'bonus' => 0,
        'attendance_deduction' => 0, 'loan_deduction' => 0, 'other_deduction' => 500,
    ])->assertSessionHasErrors('other_deduction');
    $this->actingAs($this->treasurer)->post(route('admin.payroll.store'), [
        'staff_profile_id' => $this->budi->id, 'month' => $this->month, 'base_salary' => 1, 'allowance' => 0, 'teaching_hours' => 0,
        'hourly_rate' => 0, 'bonus' => 0, 'attendance_deduction' => 0, 'loan_deduction' => 0, 'other_deduction' => 0,
    ])->assertSessionHasErrors('staff_profile_id');

    $this->actingAs($this->treasurer)->post(route('admin.payroll.pay'), [
        'slip_ids' => [$ani->id, $budi->id], 'funding_account_id' => $this->fund->id, 'cash_box_id' => $this->bankBoxId, 'paid_date' => $this->today,
    ])->assertSessionHasNoErrors();

    expect(PayrollSlip::query()->where('status', 'paid')->count())->toBe(2)
        ->and((int) CashEntry::query()->where('source_type', 'payroll')->sum('amount'))->toBe(3_200_000);

    // Dibayar ulang ditolak; slip dibayar tidak bisa diubah.
    $this->actingAs($this->treasurer)->post(route('admin.payroll.pay'), [
        'slip_ids' => [$ani->id], 'funding_account_id' => $this->fund->id, 'cash_box_id' => $this->bankBoxId, 'paid_date' => $this->today,
    ])->assertSessionHasErrors('slip_ids');

    $this->actingAs($this->treasurer)->get(route('admin.payroll.index', ['unit' => $this->unit->id, 'month' => $this->month]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/payroll')
            ->where('summary.paid', 2)->where('summary.paid_total', 3_200_000)->has('rows', 2));

    $this->actingAs($this->treasurer)->get(route('admin.payroll.slip', $ani))->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('bayar ditolak bila saldo sumber dana kurang (semua atau tidak sama sekali); batal slip membuat entri pembalik', function (): void {
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => $this->month]);
    PayrollSlip::query()->where('staff_profile_id', $this->budi->id)->sole()->update(['base_salary' => 4_000_000]);
    $ids = PayrollSlip::query()->orderBy('id')->pluck('id')->all();

    $this->actingAs($this->treasurer)->post(route('admin.payroll.pay'), [
        'slip_ids' => $ids, 'funding_account_id' => $this->fund->id, 'cash_box_id' => $this->bankBoxId, 'paid_date' => $this->today,
    ])->assertSessionHasErrors('amount');
    expect(PayrollSlip::query()->where('status', 'paid')->count())->toBe(0)
        ->and(CashEntry::query()->where('source_type', 'payroll')->count())->toBe(0);

    $ani = PayrollSlip::query()->where('staff_profile_id', $this->ani->id)->sole();
    $this->actingAs($this->treasurer)->post(route('admin.payroll.pay'), [
        'slip_ids' => [$ani->id], 'funding_account_id' => $this->fund->id, 'cash_box_id' => $this->cashBoxId, 'paid_date' => $this->today,
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->treasurer)->post(route('admin.cash-book.reverse', $ani->fresh()->cash_entry_id), ['reason' => 'Salah'])->assertSessionHasErrors('reason');

    $this->actingAs($this->treasurer)->post(route('admin.payroll.cancel', $ani), ['reason' => 'Nominal salah'])->assertSessionHasNoErrors();
    expect($ani->fresh()->status)->toBe('cancelled')
        ->and(CashEntry::query()->where('reverses_entry_id', $ani->fresh()->cash_entry_id)->exists())->toBeTrue();

    // Setelah batal, draf baru boleh dibuat lagi.
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => $this->month]);
    expect(PayrollSlip::query()->where('staff_profile_id', $this->ani->id)->where('status', 'draft')->exists())->toBeTrue();

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($teacher)->get(route('admin.payroll.index'))->assertForbidden();
});

test('draf gaji memotong absensi otomatis sesuai aturan Denda & Potongan unit', function (): void {
    $this->unit->update(['attendance_settings' => ['check_in_opens_at' => '06:00', 'late_after' => '07:00', 'absent_after' => '09:00', 'check_out_opens_at' => '12:00']]);
    $rule = fn (string $kind, int $min, int $amount) => StaffAttendancePenalty::query()->create(['unit_id' => $this->unit->id, 'name' => $kind.$min, 'kind' => $kind, 'min_minutes' => $min, 'amount' => $amount, 'is_active' => true]);
    $rule('late', 10, 10_000);
    $rule('late', 30, 25_000);
    $rule('absent', 0, 50_000);
    $rule('sick', 0, 0);

    $month = CarbonImmutable::parse('2026-10-01', 'Asia/Makassar');
    $at = fn (string $d, string $t) => CarbonImmutable::parse("{$d} {$t}", 'Asia/Makassar')->setTimezone(AppTimezone::name());
    $row = fn (string $d, string $status, ?string $in = null, ?string $out = null) => StaffAttendance::query()->create([
        'user_id' => $this->ani->user_id, 'work_date' => $d, 'status' => $status, 'source' => 'manual',
        'check_in_at' => $in ? $at($d, $in) : null, 'check_out_at' => $out ? $at($d, $out) : null,
        'verified_at' => now(),
    ]);
    $row('2026-10-05', 'late', '07:05', '13:00');  // di bawah toleransi 10 menit → bebas
    $row('2026-10-06', 'late', '07:15', '13:00');  // 15 menit → 10.000
    $row('2026-10-07', 'late', '07:45', '13:00');  // 45 menit → 25.000
    $row('2026-10-08', 'absent');                  // 50.000
    $row('2026-10-09', 'sick');                    // 0
    $row('2026-11-02', 'absent');                  // bulan lain, tidak dihitung

    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => '2026-10'])->assertSessionHasNoErrors();

    $slip = PayrollSlip::query()->where('staff_profile_id', $this->ani->id)->sole();
    expect($slip->attendance_deduction)->toBe(85_000)
        ->and($slip->notes)->toBe('Potongan absensi otomatis: 2× terlambat, 1× alpa.')
        ->and(PayrollSlip::query()->where('staff_profile_id', $this->budi->id)->sole()->attendance_deduction)->toBe(0)
        ->and($month->month)->toBe(10);
});
