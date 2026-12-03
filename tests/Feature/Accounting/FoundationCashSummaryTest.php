<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\FeeTypeCategory;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission as PermEnum;
use App\Enums\Role;
use App\Models\CashAccount;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Dashboard\FoundationModulesService;
use App\Services\Features\FeatureFlags;
use Carbon\CarbonImmutable;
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
    $this->today = now('Asia/Makassar')->toDateString();
});

it('menghitung 5 kartu ringkasan, saldo per rekening sama dengan Buku Kas, mutasi terpisah, dan konsolidasi = jumlah unit', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $ledger = app(CashLedgerService::class);

    $miCash = $cashBoxes->defaultFor($this->mi->id, 'cash');
    $miBank = $cashBoxes->defaultFor($this->mi->id, 'bank');
    $raCash = $cashBoxes->defaultFor($this->ra->id, 'cash');

    // Siswa MI bayar sebagian SPP 350rb dari 500rb (sisa piutang 150rb).
    $miStudent = Student::factory()->create(['unit_id' => $this->mi->id]);
    $sppMi = FeeType::factory()->create(['unit_id' => $this->mi->id, 'name' => 'SPP MI', 'category' => FeeTypeCategory::Spp]);
    $invMi = Invoice::factory()->create([
        'student_id' => $miStudent->id,
        'fee_type_id' => $sppMi->id,
        'amount' => 500_000,
        'due_date' => $this->today,
        'status' => InvoiceStatus::Unpaid,
    ]);
    app(ManualPaymentService::class)->receive($this->admin, $miStudent, PaymentMethod::Cash, [
        ['invoice_id' => $invMi->id, 'amount' => 350_000],
    ]);

    // Pengeluaran MI 100rb & mutasi antar rekening MI 200rb.
    $miExp = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'ATK MI', 'direction' => CashAccount::OUT, 'is_active' => true]);
    $miFeeAcc = CashAccount::query()->where('unit_id', $this->mi->id)->where('system_key', 'fee_'.$sppMi->id)->firstOrFail();
    $ledger->record([
        'unit_id' => $this->mi->id,
        'entry_date' => $this->today,
        'cash_account_id' => $miExp->id,
        'funding_account_id' => $miFeeAcc->id,
        'amount' => 100_000,
        'cash_box_id' => $miCash->id,
        'description' => 'Beli ATK MI',
    ], $this->admin);
    $ledger->transfer($miCash, $miBank, 200_000, $this->today, 'Setor ke bank MI', $this->admin);

    // Pemasukan RA 400rb & piutang RA 250rb.
    $raStudent = Student::factory()->create(['unit_id' => $this->ra->id]);
    $sppRa = FeeType::factory()->create(['unit_id' => $this->ra->id, 'name' => 'SPP RA', 'category' => FeeTypeCategory::Spp]);
    Invoice::factory()->create([
        'student_id' => $raStudent->id,
        'fee_type_id' => $sppRa->id,
        'amount' => 250_000,
        'due_date' => $this->today,
        'status' => InvoiceStatus::Unpaid,
    ]);
    $raIn = CashAccount::query()->create(['unit_id' => $this->ra->id, 'name' => 'Infaq RA', 'direction' => CashAccount::IN, 'is_active' => true]);
    $ledger->record([
        'unit_id' => $this->ra->id,
        'entry_date' => $this->today,
        'cash_account_id' => $raIn->id,
        'amount' => 400_000,
        'cash_box_id' => $raCash->id,
        'description' => 'Infaq RA',
    ], $this->admin);

    $end = CarbonImmutable::parse($this->today, 'Asia/Makassar')->endOfDay();
    $start = $end->startOfMonth();
    $summary = app(FoundationModulesService::class)->cash(null, $start, $end);

    expect($summary['in']['total'])->toBe(750_000)
        ->and($summary['out']['total'])->toBe(100_000)
        ->and($summary['surplus'])->toBe(650_000)
        ->and($summary['receivables'])->toBe(400_000)
        ->and($summary['balance'])->toBe(650_000)
        ->and($summary['transfer_total'])->toBe(200_000);

    // Saldo per rekening sama persis dengan CashLedgerService::cashBoxBalance.
    $boxes = collect($summary['cash_boxes'])->keyBy('id');
    expect($boxes[$miCash->id]['balance'])->toBe($ledger->cashBoxBalance($miCash->id))
        ->and($boxes[$miCash->id]['balance'])->toBe(50_000)
        ->and($boxes[$miBank->id]['balance'])->toBe($ledger->cashBoxBalance($miBank->id))
        ->and($boxes[$miBank->id]['balance'])->toBe(200_000)
        ->and($boxes[$raCash->id]['balance'])->toBe($ledger->cashBoxBalance($raCash->id))
        ->and($boxes[$raCash->id]['balance'])->toBe(400_000);

    // Konsolidasi = jumlah unit.
    $byUnit = collect($summary['by_unit']);
    expect($byUnit->sum('in'))->toBe($summary['in']['total'])
        ->and($byUnit->sum('out'))->toBe($summary['out']['total'])
        ->and($byUnit->sum('surplus'))->toBe($summary['surplus'])
        ->and($byUnit->sum('receivables'))->toBe($summary['receivables'])
        ->and($byUnit->sum('balance'))->toBe($summary['balance']);

    // Buku Kas menampilkan cashSummary yang sama untuk unit MI.
    $this->actingAs($this->admin)
        ->get(route('admin.cash-book.index', ['unit' => $this->mi->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cashSummary.in.total', 350_000)
            ->where('cashSummary.out.total', 100_000)
            ->where('cashSummary.surplus', 250_000)
            ->where('cashSummary.receivables', 150_000)
            ->where('cashSummary.balance', 250_000)
            ->where('cashSummary.transfer_total', 200_000)
        );
});

it('mengizinkan Pembina Yayasan melihat ringkasan 5 kartu dan saldo rekening di Dasbor Yayasan', function (): void {
    $advisor = User::factory()->create();
    $advisor->assignRole(Role::FoundationAdvisor->value);

    $this->actingAs($advisor)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('yayasan.ledger.in.total')
            ->has('yayasan.ledger.out.total')
            ->has('yayasan.ledger.surplus')
            ->has('yayasan.ledger.receivables')
            ->has('yayasan.ledger.balance')
            ->has('yayasan.ledger.cash_boxes')
            ->has('yayasan.ledger.by_unit')
        );
});
