<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role as RoleEnum;
use App\Models\CashAccount;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\LedgerAccount;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\LedgerAccountService;
use App\Services\Accounting\LedgerReportService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->treasurer);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->grant = CashAccount::query()->create(['unit_id' => $this->unit->id, 'name' => 'Hibah', 'direction' => 'in', 'is_active' => true]);
    $this->power = CashAccount::query()->create(['unit_id' => $this->unit->id, 'name' => 'Listrik', 'direction' => 'out', 'is_active' => true]);
    $this->today = now('Asia/Makassar')->toDateString();
    $this->ids = app(LedgerAccountService::class)->ensureDefaults($this->unit->id);

    $bankBoxId = app(CashBoxService::class)->defaultFor($this->unit->id, 'bank')->id;
    $cashBoxId = app(CashBoxService::class)->defaultFor($this->unit->id, 'cash')->id;

    $this->actingAs($this->treasurer)->post(route('admin.external-income.store'), [
        'cash_account_id' => $this->grant->id, 'counterparty' => 'Mitra', 'cash_box_id' => $bankBoxId,
        'amount' => 1_000_000, 'entry_date' => $this->today, 'description' => 'Hibah masuk',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->treasurer)->post(route('admin.cash-book.expense'), [
        'unit_id' => $this->unit->id, 'cash_account_id' => $this->power->id, 'funding_account_id' => $this->grant->id,
        'cash_box_id' => $cashBoxId, 'amount' => 300_000, 'entry_date' => $this->today, 'description' => 'Bayar listrik',
    ])->assertSessionHasNoErrors();
});

test('transaksi kas diturunkan menjadi jurnal berpasangan dan laporan seimbang', function (): void {
    $report = app(LedgerReportService::class);

    $sheet = $report->balanceSheet($this->unit->id, $this->today);
    expect($sheet['total_assets'])->toBe(700_000)
        ->and($sheet['earnings'])->toBe(700_000)
        ->and($sheet['difference'])->toBe(0);

    $pl = $report->profitLoss($this->unit->id, $this->today, $this->today);
    expect($pl['total_income'])->toBe(1_000_000)
        ->and($pl['total_expense'])->toBe(300_000)
        ->and($pl['net'])->toBe(700_000);
});

test('pos baru langsung punya akun 1:1, ganti nama sinkron, dan Laba Rugi memisahkan SPP MI dan Uang Pangkal MI', function (): void {
    $this->actingAs($this->treasurer)->post(route('admin.cash-accounts.store'), [
        'unit_id' => $this->unit->id,
        'direction' => 'in',
        'ledger_type' => 'income',
        'name' => 'Donasi Alumni',
        'is_active' => '1',
    ])->assertRedirect();

    $donasi = CashAccount::query()->where('unit_id', $this->unit->id)->where('name', 'Donasi Alumni')->firstOrFail();
    expect($donasi->ledger_type)->toBe('income')
        ->and($donasi->ledger_account_id)->not->toBeNull();

    $ledgerAcc = LedgerAccount::query()->findOrFail($donasi->ledger_account_id);
    expect($ledgerAcc->name)->toBe('Donasi Alumni')
        ->and($ledgerAcc->code)->toStartWith('4-')
        ->and($ledgerAcc->type)->toBe('income');

    // Ganti nama pos otomatis mengganti nama akun pembukuan 1:1.
    $this->actingAs($this->treasurer)->put(route('admin.cash-accounts.update', $donasi), [
        'unit_id' => $this->unit->id,
        'direction' => 'in',
        'ledger_type' => 'income',
        'name' => 'Donasi Alumni Tetap',
        'is_active' => '1',
    ])->assertRedirect();
    expect($ledgerAcc->fresh()->name)->toBe('Donasi Alumni Tetap');

    // Laba Rugi MI memisahkan Pendapatan SPP MI dan Pendapatan Uang Pangkal MI.
    $student = Student::factory()->create(['unit_id' => $this->unit->id]);
    $spp = FeeType::factory()->create(['unit_id' => $this->unit->id, 'name' => 'SPP MI']);
    $pangkal = FeeType::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Uang Pangkal MI']);
    $invSpp = Invoice::factory()->create(['student_id' => $student->id, 'fee_type_id' => $spp->id, 'amount' => 350_000, 'status' => InvoiceStatus::Unpaid]);
    $invPangkal = Invoice::factory()->create(['student_id' => $student->id, 'fee_type_id' => $pangkal->id, 'amount' => 1_500_000, 'status' => InvoiceStatus::Unpaid]);

    app(ManualPaymentService::class)->receive($this->treasurer, $student, PaymentMethod::Cash, [
        ['invoice_id' => $invSpp->id, 'amount' => 350_000],
        ['invoice_id' => $invPangkal->id, 'amount' => 1_500_000],
    ]);

    $report = app(LedgerReportService::class);
    $pl = $report->profitLoss($this->unit->id, $this->today, $this->today);
    $incomeNames = collect($pl['income'])->pluck('name')->all();
    expect($incomeNames)->toContain('Pendapatan SPP MI', 'Pendapatan Uang Pangkal MI');

    // Total debit dan kredit neraca saldo seimbang.
    $computed = $report->compute($this->unit->id, $this->today, $this->today);
    $totalDebit = array_sum(array_column($computed['rows'], 'debit'));
    $totalCredit = array_sum(array_column($computed['rows'], 'credit'));
    expect($totalDebit)->toBe($totalCredit)
        ->and($totalDebit)->toBe(1_000_000 + 300_000 + 350_000 + 1_500_000);
});

test('jurnal manual harus seimbang, ikut ke neraca, dan dikoreksi lewat jurnal pembalik', function (): void {
    $payload = fn (array $lines): array => [
        'unit_id' => $this->unit->id, 'entry_date' => $this->today, 'description' => 'Saldo awal kas', 'lines' => $lines,
    ];

    $this->actingAs($this->treasurer)->post(route('admin.journals.store'), $payload([
        ['ledger_account_id' => $this->ids['kas'], 'debit' => 500_000, 'credit' => 0],
        ['ledger_account_id' => $this->ids['equity'], 'debit' => 0, 'credit' => 400_000],
    ]))->assertSessionHasErrors('lines');
    expect(Journal::query()->count())->toBe(0);

    $this->actingAs($this->treasurer)->post(route('admin.journals.store'), $payload([
        ['ledger_account_id' => $this->ids['kas'], 'debit' => 500_000, 'credit' => 0],
        ['ledger_account_id' => $this->ids['equity'], 'debit' => 0, 'credit' => 500_000],
    ]))->assertSessionHasNoErrors();

    $journal = Journal::query()->firstOrFail();
    expect($journal->number)->toStartWith('JU/');
    $sheet = app(LedgerReportService::class)->balanceSheet($this->unit->id, $this->today);
    expect($sheet['total_assets'])->toBe(1_200_000)->and($sheet['difference'])->toBe(0);

    $this->actingAs($this->treasurer)->post(route('admin.journals.reverse', $journal), ['reason' => 'Salah input'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->treasurer)->post(route('admin.journals.reverse', $journal), ['reason' => 'Lagi'])
        ->assertSessionHasErrors('reason');
    $sheet = app(LedgerReportService::class)->balanceSheet($this->unit->id, $this->today);
    expect($sheet['total_assets'])->toBe(700_000);
});

test('halaman pembukuan terbuka, bisa diekspor, rute pemetaan lama 404, dan hanya untuk peran yang berhak', function (): void {
    $this->actingAs($this->treasurer);
    foreach (['admin.ledger-accounts.index', 'admin.journals.index', 'admin.ledger-report.index', 'admin.profit-loss.index', 'admin.balance-sheet.index'] as $name) {
        $this->get(route($name, ['unit' => $this->unit->id]))->assertOk();
    }

    $this->get('/akuntansi/pemetaan-akun')->assertNotFound();
    expect(Schema::hasTable('ledger_mappings'))->toBeFalse();

    $this->get(route('admin.ledger-report.index', ['unit' => $this->unit->id, 'account' => $this->ids['kas']]))
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/ledger-report')->where('ledger.opening', 0)->has('ledger.rows', 1));

    foreach (['admin.ledger-report.index', 'admin.profit-loss.index', 'admin.balance-sheet.index', 'admin.ledger-accounts.index', 'admin.journals.index'] as $name) {
        foreach (['pdf', 'excel'] as $format) {
            $this->get(route($name, ['unit' => $this->unit->id, 'export' => $format]))->assertOk();
        }
    }

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($teacher)->get(route('admin.journals.index'))->assertForbidden();
    $this->actingAs($teacher)->post(route('admin.journals.store'), [])->assertForbidden();
});

test('laporan laba rugi tampil dengan nama Laporan Penghasilan Komprehensif di menu dan berkas ekspor', function (): void {
    $this->actingAs($this->treasurer);
    $response = $this->get(route('admin.profit-loss.index', ['unit' => $this->unit->id]))->assertOk();
    $props = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR);
    expect($props)->toContain('Laporan Penghasilan Komprehensif')->not->toContain('Laporan Laba Rugi');

    foreach (['pdf', 'excel'] as $format) {
        $disposition = (string) $this->get(route('admin.profit-loss.index', ['unit' => $this->unit->id, 'export' => $format]))
            ->assertOk()->headers->get('content-disposition');
        expect($disposition)->toContain('laporan-penghasilan-komprehensif-');
    }
});

test('akun bawaan tidak bisa dihapus dan akun yang terhubung ke pos kas tidak bisa dihapus', function (): void {
    $this->actingAs($this->treasurer)->delete(route('admin.ledger-accounts.destroy', $this->ids['kas']))->assertSessionHasErrors('master');

    app(LedgerAccountService::class)->ensureCashAccountLedger($this->grant);
    $acc = LedgerAccount::query()->findOrFail($this->grant->fresh()->ledger_account_id);
    $this->actingAs($this->treasurer)->delete(route('admin.ledger-accounts.destroy', $acc))->assertSessionHasErrors('master');
    expect(LedgerAccount::query()->whereKey($acc->id)->exists())->toBeTrue();
});
