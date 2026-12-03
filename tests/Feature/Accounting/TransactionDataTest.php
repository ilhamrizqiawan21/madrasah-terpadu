<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\FeeTypeCategory;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission as PermEnum;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Features\FeatureFlags;
use App\Services\Wallet\WalletService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->admin->givePermissionTo(PermEnum::CashBookManage->value);

    app(FeatureFlags::class)->update([
        Feature::CashBook->value => true,
        Feature::Billing->value => true,
        Feature::Wallet->value => true,
    ], $this->admin);

    $this->mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqamah']);
    $this->ra = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqamah']);

    $this->raTreasurer = User::factory()->create();
    $this->raTreasurer->assignRole(Role::Treasurer->value);
    $this->raTreasurer->givePermissionTo(PermEnum::CashBookView->value);
    StaffProfile::factory()->create(['user_id' => $this->raTreasurer->id, 'unit_id' => $this->ra->id]);

    $this->today = now('Asia/Makassar')->toDateString();
});

it('mengecualikan entri SPP dari Data Transaksi dan mendukung filter, ringkasan, ekspor, serta IDOR unit', function (): void {
    $student = Student::factory()->create(['unit_id' => $this->mi->id, 'nis' => '2026001', 'name' => 'Aisyah']);
    $spp = FeeType::factory()->create(['unit_id' => $this->mi->id, 'name' => 'SPP MI', 'category' => FeeTypeCategory::Spp]);
    $pangkal = FeeType::factory()->create(['unit_id' => $this->mi->id, 'name' => 'Uang Pangkal MI', 'category' => FeeTypeCategory::Other]);

    $invSpp = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $spp->id,
        'amount' => 350_000,
        'status' => InvoiceStatus::Unpaid,
        'period' => '2026-07-01',
    ]);
    $invPangkal = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $pangkal->id,
        'amount' => 1_500_000,
        'status' => InvoiceStatus::Unpaid,
        'period' => '2026-07-01',
    ]);

    app(ManualPaymentService::class)->receive($this->admin, $student, PaymentMethod::Cash, [
        ['invoice_id' => $invSpp->id, 'amount' => 350_000],
        ['invoice_id' => $invPangkal->id, 'amount' => 1_500_000],
    ]);

    app(WalletService::class)->topUp($student, 50_000, 'topup-cash:tx-1', $this->admin, 'Isi saldo');

    $miCash = app(CashBoxService::class)->defaultFor($this->mi->id, 'cash');
    $grant = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Hibah MI', 'direction' => CashAccount::IN, 'is_active' => true]);
    $power = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Listrik MI', 'direction' => CashAccount::OUT, 'is_active' => true]);
    $ledger = app(CashLedgerService::class);
    $ledger->record([
        'unit_id' => $this->mi->id,
        'entry_date' => $this->today,
        'cash_account_id' => $grant->id,
        'amount' => 400_000,
        'cash_box_id' => $miCash->id,
        'description' => 'Hibah non-SPP',
        'source_type' => 'external_income',
    ], $this->admin);
    $ledger->record([
        'unit_id' => $this->mi->id,
        'entry_date' => $this->today,
        'cash_account_id' => $power->id,
        'funding_account_id' => $grant->id,
        'amount' => 100_000,
        'cash_box_id' => $miCash->id,
        'description' => 'Bayar listrik',
        'source_type' => 'expense',
    ], $this->admin);

    // Total non-SPP masuk = 1.500.000 + 50.000 + 400.000 = 1.950.000 (SPP 350.000 TIDAK masuk!).
    // Total keluar = 100.000.
    $this->actingAs($this->admin)
        ->get(route('admin.transactions.index', ['unit' => $this->mi->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/accounting/transactions')
            ->has('rows.data', 4)
            ->where('summary.total_in', 1_950_000)
            ->where('summary.total_out', 100_000)
            ->where('summary.net', 1_850_000)
        );

    // Filter arah keluar -> hanya 1 baris (Bayar listrik).
    $this->actingAs($this->admin)
        ->get(route('admin.transactions.index', ['unit' => $this->mi->id, 'direction' => 'out']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows.data', 1)
            ->where('rows.data.0.description', 'Bayar listrik')
        );

    // Ekspor PDF & Excel berhasil.
    $this->actingAs($this->admin)
        ->get(route('admin.transactions.pdf', ['unit' => $this->mi->id]))
        ->assertOk();
    $this->actingAs($this->admin)
        ->get(route('admin.transactions.excel', ['unit' => $this->mi->id]))
        ->assertOk();

    // Bendahara RA tidak boleh membuka Data Transaksi MI lewat ?unit=.
    $this->actingAs($this->raTreasurer)
        ->get(route('admin.transactions.index', ['unit' => $this->mi->id]))
        ->assertForbidden();
});

it('memformat keterangan baku multi-bulan dan multi-jenis melalui CashEntryDescriber', function (): void {
    $ay = AcademicYear::factory()->create(['is_active' => true]);
    $classroom = Classroom::factory()->create(['unit_id' => $this->mi->id, 'academic_year_id' => $ay->id, 'name' => 'Kelas 1A']);
    $student = Student::factory()->create(['unit_id' => $this->mi->id, 'nis' => '2026099', 'name' => 'Zaid']);
    Enrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $ay->id,
        'status' => 'active',
        'enrolled_at' => $this->today,
    ]);

    $spp = FeeType::factory()->create(['unit_id' => $this->mi->id, 'name' => 'SPP MI', 'category' => FeeTypeCategory::Spp]);
    $book = FeeType::factory()->create(['unit_id' => $this->mi->id, 'name' => 'Buku Paket', 'category' => FeeTypeCategory::Other]);

    $invJul = Invoice::factory()->create(['student_id' => $student->id, 'fee_type_id' => $spp->id, 'amount' => 350_000, 'period' => '2026-07-01', 'status' => InvoiceStatus::Unpaid]);
    $invAug = Invoice::factory()->create(['student_id' => $student->id, 'fee_type_id' => $spp->id, 'amount' => 350_000, 'period' => '2026-08-01', 'status' => InvoiceStatus::Unpaid]);
    $invSep = Invoice::factory()->create(['student_id' => $student->id, 'fee_type_id' => $spp->id, 'amount' => 350_000, 'period' => '2026-09-01', 'status' => InvoiceStatus::Unpaid]);
    $invBook = Invoice::factory()->create(['student_id' => $student->id, 'fee_type_id' => $book->id, 'amount' => 150_000, 'period' => '2026-07-01', 'status' => InvoiceStatus::Unpaid]);

    $payment = app(ManualPaymentService::class)->receive($this->admin, $student, PaymentMethod::Transfer, [
        ['invoice_id' => $invJul->id, 'amount' => 350_000],
        ['invoice_id' => $invAug->id, 'amount' => 350_000],
        ['invoice_id' => $invSep->id, 'amount' => 350_000],
        ['invoice_id' => $invBook->id, 'amount' => 150_000],
    ]);

    $entries = CashEntry::query()
        ->where('source_type', 'payment')
        ->where('source_id', $payment->id)
        ->orderBy('id')
        ->get();

    expect($entries)->toHaveCount(2);
    $descriptions = $entries->pluck('description')->all();
    expect($descriptions)->toContain(
        'SPP MI Jul–Sep 2026 · Zaid (2026099, Kelas 1A) · Transfer bank',
        'Buku Paket Jul 2026 · Zaid (2026099, Kelas 1A) · Transfer bank',
    );
});
