<?php

declare(strict_types=1);

use App\Enums\BillingTargetType;
use App\Enums\Feature;
use App\Enums\FeeRecurrence;
use App\Enums\FeeTypeCategory;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission as PermEnum;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\Classroom;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Billing\BillingRunService;
use App\Services\Billing\FeeTypeService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Dashboard\FoundationDashboardService;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->admin->givePermissionTo(PermEnum::CashBookManage->value);
    $this->admin->givePermissionTo(PermEnum::CashBookView->value);
    $this->admin->givePermissionTo(PermEnum::InvoicesView->value);

    app(FeatureFlags::class)->update([
        Feature::CashBook->value => true,
        Feature::Billing->value => true,
        Feature::Wallet->value => true,
    ], $this->admin);

    $this->mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqamah']);
    $this->ra = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqamah']);
    $this->today = now('Asia/Makassar')->toDateString();
});

it('memisahkan komposisi dasbor per jenis tagihan dan unit', function (): void {
    $miStudent = Student::factory()->create(['unit_id' => $this->mi->id]);
    $raStudent = Student::factory()->create(['unit_id' => $this->ra->id]);

    $sppMi = FeeType::factory()->create(['unit_id' => $this->mi->id, 'name' => 'SPP MI', 'category' => FeeTypeCategory::Spp]);
    $sppRa = FeeType::factory()->create(['unit_id' => $this->ra->id, 'name' => 'SPP RA', 'category' => FeeTypeCategory::Spp]);

    $invMi = Invoice::factory()->create(['student_id' => $miStudent->id, 'fee_type_id' => $sppMi->id, 'amount' => 350_000, 'status' => InvoiceStatus::Unpaid]);
    $invRa = Invoice::factory()->create(['student_id' => $raStudent->id, 'fee_type_id' => $sppRa->id, 'amount' => 450_000, 'status' => InvoiceStatus::Unpaid]);

    $payments = app(ManualPaymentService::class);
    $payments->receive($this->admin, $miStudent, PaymentMethod::Cash, [['invoice_id' => $invMi->id, 'amount' => 350_000]]);
    $payments->receive($this->admin, $raStudent, PaymentMethod::Cash, [['invoice_id' => $invRa->id, 'amount' => 450_000]]);

    $data = app(FoundationDashboardService::class)->build(null, 'this_month');
    $labels = collect($data['composition'])->pluck('amount', 'label')->all();

    expect($labels)->toHaveKey('SPP MI', 350_000)
        ->toHaveKey('SPP RA', 450_000);
});

it('mewajibkan unit_id pada kategori SPP dan menolak generator tagihan lintas unit', function (): void {
    $feeService = app(FeeTypeService::class);

    expect(fn () => $feeService->create($this->admin, [
        'unit_id' => null,
        'name' => 'SPP Global',
        'category' => FeeTypeCategory::Spp->value,
        'recurrence' => FeeRecurrence::Monthly->value,
        'default_amount' => 300_000,
    ]))->toThrow(ValidationException::class, 'wajib memilih unit');

    $sppMi = $feeService->create($this->admin, [
        'unit_id' => $this->mi->id,
        'name' => 'SPP MI',
        'category' => FeeTypeCategory::Spp->value,
        'recurrence' => FeeRecurrence::Monthly->value,
        'default_amount' => 350_000,
    ]);

    $ay = AcademicYear::factory()->create(['is_active' => true]);
    $raClass = Classroom::factory()->create(['unit_id' => $this->ra->id, 'academic_year_id' => $ay->id]);
    $raStudent = Student::factory()->create(['unit_id' => $this->ra->id]);

    $runService = app(BillingRunService::class);

    expect(fn () => $runService->preview($this->admin, [
        'fee_type_id' => $sppMi->id,
        'target_type' => BillingTargetType::Unit->value,
        'unit_id' => $this->ra->id,
        'due_date' => $this->today,
    ]))->toThrow(ValidationException::class, 'Unit tujuan harus sama');

    expect(fn () => $runService->preview($this->admin, [
        'fee_type_id' => $sppMi->id,
        'target_type' => BillingTargetType::Classroom->value,
        'classroom_id' => $raClass->id,
        'due_date' => $this->today,
    ]))->toThrow(ValidationException::class, 'Rombel tujuan harus berada pada unit yang sama');

    expect(fn () => $runService->preview($this->admin, [
        'fee_type_id' => $sppMi->id,
        'target_type' => BillingTargetType::Students->value,
        'student_ids' => [$raStudent->id],
        'due_date' => $this->today,
    ]))->toThrow(ValidationException::class, 'Semua siswa harus berada pada unit yang sama');
});

it('memisahkan angka laporan per unit dan menyusun kolom konsolidasi pada Semua unit', function (): void {
    $ledger = app(CashLedgerService::class);
    $cashBoxes = app(CashBoxService::class);

    $miIn = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Infaq MI', 'direction' => CashAccount::IN, 'is_active' => true]);
    $raIn = CashAccount::query()->create(['unit_id' => $this->ra->id, 'name' => 'Infaq RA', 'direction' => CashAccount::IN, 'is_active' => true]);

    $ledger->record([
        'unit_id' => $this->mi->id,
        'entry_date' => $this->today,
        'cash_account_id' => $miIn->id,
        'amount' => 300_000,
        'cash_box_id' => $cashBoxes->defaultFor($this->mi->id, 'cash')->id,
        'description' => 'Infaq MI',
    ], $this->admin);
    $ledger->record([
        'unit_id' => $this->ra->id,
        'entry_date' => $this->today,
        'cash_account_id' => $raIn->id,
        'amount' => 200_000,
        'cash_box_id' => $cashBoxes->defaultFor($this->ra->id, 'cash')->id,
        'description' => 'Infaq RA',
    ], $this->admin);

    // Filter unit MI tidak memuat angka RA.
    $this->actingAs($this->admin)
        ->get(route('admin.reports.finance.cashflow', ['unit' => $this->mi->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.in', 300_000)
            ->where('unitConsolidation', null)
        );

    // Semua unit menampilkan kolom konsolidasi MI | RA | Total dengan Total = MI + RA.
    $this->actingAs($this->admin)
        ->get(route('admin.reports.finance.cashflow'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.in', 500_000)
            ->where('unitConsolidation.columns', ['MI', 'RA', 'Total'])
            ->where('unitConsolidation.rows.0.values.MI', 300_000)
            ->where('unitConsolidation.rows.0.values.RA', 200_000)
            ->where('unitConsolidation.rows.0.values.Total', 500_000)
        );
});
