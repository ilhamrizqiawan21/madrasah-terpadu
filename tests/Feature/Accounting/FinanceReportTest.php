<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role as RoleEnum;
use App\Models\BosActivity;
use App\Models\BosTranche;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Features\FeatureFlags;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->treasurer);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->today = now('Asia/Makassar')->toDateString();
    $this->year = now('Asia/Makassar')->year;
});

test('laporan kas BOS merangkum termin, pagu, realisasi, dan saldo per unit', function (): void {
    $bankBoxId = app(CashBoxService::class)->defaultFor($this->unit->id, 'bank')->id;
    $this->actingAs($this->treasurer)->post(route('admin.bos-tranches.store'), [
        'unit_id' => $this->unit->id, 'fiscal_year' => $this->year, 'fund_type' => 'reguler', 'name' => 'Tahap 1', 'received_date' => $this->today, 'amount' => 1_000_000, 'cash_box_id' => $bankBoxId,
    ]);
    $this->actingAs($this->treasurer)->post(route('admin.bos-rkas.store'), ['bos_tranche_id' => BosTranche::query()->sole()->id, 'name' => 'ATK', 'budget' => 600_000]);
    $this->actingAs($this->treasurer)->post(route('admin.bos-bku.store'), [
        'bos_activity_id' => BosActivity::query()->sole()->id, 'spent_date' => $this->today, 'amount' => 250_000, 'cash_box_id' => $bankBoxId, 'description' => 'Kertas',
    ]);

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.bos', ['year' => $this->year]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/finance-bos')
            ->where('rows.0.in', 1_000_000)->where('rows.0.out', 250_000)->where('rows.0.closing', 750_000)
            ->where('rows.0.budget', 600_000)->where('rows.0.tranches.0.spent', 250_000));

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.bos', ['year' => $this->year, 'export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.bos', ['year' => $this->year, 'export' => 'excel']))->assertOk();
});

test('laporan kas ZIS menghitung saldo per kategori dan penyaluran per golongan', function (): void {
    $cashBoxId = app(CashBoxService::class)->defaultFor($this->unit->id, 'cash')->id;
    $post = fn (string $kind, string $cat, int $amount, string $type) => $this->actingAs($this->treasurer)->post(route('admin.zis.store'), [
        'unit_id' => $this->unit->id, 'kind' => $kind, 'category' => $cat, 'transaction_date' => $this->today,
        'amount' => $amount, 'cash_box_id' => $cashBoxId, 'party_type' => $type, 'party_name' => 'Fulan',
    ]);
    $post('receipt', 'zakat_fitrah', 500_000, 'guardian');
    $post('distribution', 'zakat_fitrah', 200_000, 'fakir');

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.zis'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/finance-zis')
            ->where('categories.3.key', 'zakat_fitrah')->where('categories.3.closing', 300_000)
            ->where('recipients.0.label', 'Fakir')->where('recipients.0.amount', 200_000));
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.zis', ['export' => 'excel']))->assertOk();
});

test('rekap penggajian per bulan dan per pegawai', function (): void {
    StaffProfile::query()->create([
        'user_id' => User::factory()->create(['name' => 'Ani', 'is_active' => true])->id, 'unit_id' => $this->unit->id,
        'base_salary' => 1_000_000, 'allowance' => 100_000, 'hourly_rate' => 0,
    ]);
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => now('Asia/Makassar')->format('Y-m')]);
    $month = now('Asia/Makassar')->month - 1;

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.payroll', ['year' => $this->year]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/finance-payroll')
            ->where("months.{$month}.count", 1)->where("months.{$month}.net", 1_100_000)->where("months.{$month}.paid", 0)
            ->where('staff.0.name', 'Ani'));
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.payroll', ['export' => 'pdf']))->assertOk();

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($teacher)->get(route('admin.reports.finance.payroll'))->assertForbidden();
});

test('laporan tunggakan, proyeksi pemasukan, dan arus kas', function (): void {
    Notification::fake();
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $this->treasurer);
    $student = Student::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Ali']);
    $fee = FeeType::factory()->create(['unit_id' => $this->unit->id, 'name' => 'SPP']);
    $mk = fn (string $due, string $period) => Invoice::factory()->create([
        'student_id' => $student->id, 'fee_type_id' => $fee->id, 'amount' => 200_000, 'status' => InvoiceStatus::Unpaid,
        'due_date' => $due, 'period' => $period,
    ]);
    $overdue = $mk(now('Asia/Makassar')->subMonthNoOverflow()->startOfMonth()->addDays(9)->toDateString(), now('Asia/Makassar')->subMonthNoOverflow()->startOfMonth()->toDateString());
    $current = $mk(now('Asia/Makassar')->startOfMonth()->toDateString(), now('Asia/Makassar')->startOfMonth()->toDateString());
    app(ManualPaymentService::class)->receive($this->treasurer, $student, PaymentMethod::Cash, [['invoice_id' => $current->id, 'amount' => 50_000]]);

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.arrears'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/arrears')
            ->where('summary.total', 350_000)->where('summary.students', 1)->has('rows', 2));

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.projection', ['period' => 'this_month']))
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/projection')
            ->where('rows.0.current', 200_000)->where('rows.0.arrears', 0)->where('rows.0.paid', 50_000));
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.projection', ['period' => 'this_month', 'with_arrears' => 1]))
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.arrears', 200_000)->where('rows.0.target', 400_000));

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.cashflow', ['period' => 'this_month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/cashflow')
            ->where('summary.in', 50_000)->where('rows.1.amount', 50_000)->where('rows.2.label', 'Jumlah penerimaan operasi'));
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.cashflow', ['export' => 'pdf']))->assertOk();
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.arrears', ['export' => 'excel']))->assertOk();
    expect($overdue->fresh()->paid_total)->toBe(0);
});

test('laporan bulanan penggajian menghitung hari terlambat dan SPJ K7 BOS bisa dicetak', function (): void {
    $user = User::factory()->create(['name' => 'Budi', 'is_active' => true]);
    StaffProfile::query()->create(['user_id' => $user->id, 'unit_id' => $this->unit->id, 'base_salary' => 900_000, 'allowance' => 0, 'hourly_rate' => 0]);
    StaffAttendance::query()->create(['user_id' => $user->id, 'work_date' => now('Asia/Makassar')->startOfMonth()->toDateString(), 'status' => 'late', 'source' => 'manual']);
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => now('Asia/Makassar')->format('Y-m')]);

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.payroll', ['year' => $this->year, 'month' => now('Asia/Makassar')->month]))
        ->assertInertia(fn (Assert $page) => $page->where('monthSlips.0.name', 'Budi')->where('monthSlips.0.late', 1));

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.bos', ['year' => $this->year, 'export' => 'spj']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.zis', ['export' => 'mutasi']))->assertOk();
});

test('proyeksi "bulan ini" ikut menghitung tagihan yang jatuh tempo setelah hari ini', function (): void {
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $this->treasurer);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00', 'Asia/Makassar'));
    $student = Student::factory()->create(['unit_id' => $this->unit->id]);
    $fee = FeeType::factory()->create(['unit_id' => $this->unit->id, 'name' => 'SPP']);
    Invoice::factory()->create([
        'student_id' => $student->id, 'fee_type_id' => $fee->id, 'amount' => 150_000, 'status' => InvoiceStatus::Unpaid,
        'due_date' => '2026-12-10', 'period' => '2026-12-01',
    ]);

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.projection', ['period' => 'this_month']))
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.current', 150_000));
});
