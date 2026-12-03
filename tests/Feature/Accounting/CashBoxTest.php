<?php

declare(strict_types=1);

use App\Enums\Permission as PermEnum;
use App\Enums\Role;
use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\LedgerAccount;
use App\Models\Payment;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Accounting\CashPostingService;
use App\Services\Accounting\LedgerReportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    Permission::findOrCreate(PermEnum::CashBookManage->value, 'web');
    $this->mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqamah']);
    $this->ra = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqamah']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->admin->givePermissionTo(PermEnum::CashBookManage->value);

    $this->raTreasurer = User::factory()->create();
    $this->raTreasurer->assignRole(Role::Treasurer->value);
    $this->raTreasurer->givePermissionTo(PermEnum::CashBookManage->value);
    StaffProfile::factory()->create(['user_id' => $this->raTreasurer->id, 'unit_id' => $this->ra->id]);

    $this->today = now('Asia/Makassar')->toDateString();
});

it('migrasi mengisi cash_box_id per unit tanpa mengubah kolom lain dan membuat tepat dua rekening bawaan', function (): void {
    $migration = require database_path('migrations/2026_12_03_200002_add_cash_box_id_to_cash_entries.php');

    // Simulasikan entri sebelum backfill dengan cash_box_id null.
    $miIn = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Infaq MI', 'direction' => 'in']);
    $raIn = CashAccount::query()->create(['unit_id' => $this->ra->id, 'name' => 'Infaq RA', 'direction' => 'in']);

    $miCashId = DB::table('cash_entries')->insertGetId([
        'unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $miIn->id,
        'direction' => 'in', 'amount' => 150_000, 'cash_box' => 'cash', 'cash_box_id' => null,
        'funding_account_id' => $miIn->id, 'description' => 'Kas tunai MI', 'created_at' => now(),
    ]);
    $raBankId = DB::table('cash_entries')->insertGetId([
        'unit_id' => $this->ra->id, 'entry_date' => $this->today, 'cash_account_id' => $raIn->id,
        'direction' => 'in', 'amount' => 250_000, 'cash_box' => 'bank', 'cash_box_id' => null,
        'funding_account_id' => $raIn->id, 'description' => 'Transfer RA', 'created_at' => now(),
    ]);

    // Jalankan bagian backfill migrasi (hapus kolom dulu lalu up() tidak perlu; panggil up() akan gagal jika kolom sudah ada,
    // maka uji backfill melalui down()+up() pada tabel cash_entries).
    $migration->down();
    $migration->up();

    $miDefaults = CashBox::query()->where('unit_id', $this->mi->id)->where('is_default', true)->get();
    $raDefaults = CashBox::query()->where('unit_id', $this->ra->id)->where('is_default', true)->get();

    expect($miDefaults)->toHaveCount(2)
        ->and($raDefaults)->toHaveCount(2);

    $miCashBox = $miDefaults->firstWhere('kind', 'cash');
    $raBankBox = $raDefaults->firstWhere('kind', 'bank');

    $miEntry = DB::table('cash_entries')->where('id', $miCashId)->first();
    $raEntry = DB::table('cash_entries')->where('id', $raBankId)->first();

    expect((int) $miEntry->cash_box_id)->toBe($miCashBox->id)
        ->and((int) $miEntry->amount)->toBe(150_000)
        ->and($miEntry->description)->toBe('Kas tunai MI')
        ->and($miEntry->cash_box)->toBe('cash')
        ->and((int) $raEntry->cash_box_id)->toBe($raBankBox->id)
        ->and((int) $raEntry->amount)->toBe(250_000)
        ->and($raEntry->description)->toBe('Transfer RA')
        ->and($raEntry->cash_box)->toBe('bank');
});

it('menolak entri lintas unit (IDOR) baik lewat service maupun HTTP dan membatasi akses unit di Rekening Kas', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $miBox = $cashBoxes->defaultFor($this->mi->id, 'cash');
    $raBox = $cashBoxes->defaultFor($this->ra->id, 'cash');

    $miIncome = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Infaq MI', 'direction' => 'in']);
    $miExpense = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'ATK MI', 'direction' => 'out']);

    $ledger = app(CashLedgerService::class);
    $ledger->record([
        'unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $miIncome->id,
        'amount' => 500_000, 'cash_box_id' => $miBox->id, 'description' => 'Saldo awal',
    ], $this->admin);

    expect(fn () => $ledger->record([
        'unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $miExpense->id,
        'funding_account_id' => $miIncome->id, 'amount' => 50_000, 'cash_box_id' => $raBox->id, 'description' => 'Lintas unit',
    ], $this->admin))->toThrow(ValidationException::class, 'Rekening tidak aktif atau bukan milik unit ini.');

    $this->actingAs($this->admin)->post(route('admin.cash-book.expense'), [
        'unit_id' => $this->mi->id, 'cash_account_id' => $miExpense->id, 'funding_account_id' => $miIncome->id,
        'cash_box_id' => $raBox->id, 'amount' => 50_000, 'entry_date' => $this->today, 'description' => 'Lintas unit HTTP',
    ])->assertSessionHasErrors('cash_box_id');

    $this->actingAs($this->raTreasurer)->put(route('admin.cash-boxes.update', $miBox), [
        'kind' => 'cash', 'name' => 'Ubah paksa', 'is_active' => true, 'is_default' => true,
    ])->assertForbidden();

    $this->actingAs($this->raTreasurer)->patch(route('admin.cash-boxes.toggle', $miBox))->assertForbidden();
    $this->actingAs($this->raTreasurer)->delete(route('admin.cash-boxes.destroy', $miBox))->assertForbidden();
});

it('menolak rekening nonaktif untuk entri baru tetapi pembalikan entri lama tetap bisa', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $ledger = app(CashLedgerService::class);

    $extraBank = $cashBoxes->create([
        'unit_id' => $this->mi->id, 'kind' => 'bank', 'name' => 'BSI Operasional MI',
        'bank_name' => 'BSI', 'account_number' => '700111222', 'is_active' => true, 'is_default' => false,
    ], $this->admin);

    $miIncome = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Hibah MI', 'direction' => 'in']);

    $entry = $ledger->record([
        'unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $miIncome->id,
        'amount' => 200_000, 'cash_box_id' => $extraBank->id, 'description' => 'Hibah awal',
    ], $this->admin);

    $cashBoxes->toggleActive($extraBank, $this->admin);

    expect(fn () => $ledger->record([
        'unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $miIncome->id,
        'amount' => 100_000, 'cash_box_id' => $extraBank->id, 'description' => 'Entri ke nonaktif',
    ], $this->admin))->toThrow(ValidationException::class, 'Rekening tidak aktif atau bukan milik unit ini.');

    $reversal = $ledger->reverse($entry, 'Salah catat', $this->admin);
    expect($reversal->cash_box_id)->toBe($extraBank->id)
        ->and($reversal->direction)->toBe('out');
});

it('menjaga aturan rekening terpakai, bawaan tidak bisa dinonaktifkan, dan pindah bawaan mencabut yang lama', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $ledger = app(CashLedgerService::class);

    $defaultBank = $cashBoxes->defaultFor($this->mi->id, 'bank');
    $secondBank = $cashBoxes->create([
        'unit_id' => $this->mi->id, 'kind' => 'bank', 'name' => 'BRI Operasional MI',
        'bank_name' => 'BRI', 'account_number' => '001122', 'is_active' => true, 'is_default' => false,
    ], $this->admin);

    expect(fn () => $cashBoxes->toggleActive($defaultBank, $this->admin))
        ->toThrow(ValidationException::class, 'Rekening bawaan tidak bisa dinonaktifkan.');

    $miIncome = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Donasi MI', 'direction' => 'in']);
    $ledger->record([
        'unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $miIncome->id,
        'amount' => 100_000, 'cash_box_id' => $secondBank->id, 'description' => 'Donasi',
    ], $this->admin);

    expect(fn () => $cashBoxes->delete($secondBank, $this->admin))
        ->toThrow(ValidationException::class);

    $cashBoxes->setDefault($secondBank, $this->admin);
    expect($defaultBank->fresh()->is_default)->toBeFalse()
        ->and($secondBank->fresh()->is_default)->toBeTrue();
});

it('menghitung saldo per rekening sama dengan masuk dikurangi keluar dan totalnya sama dengan saldo Buku Kas unit', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $ledger = app(CashLedgerService::class);

    $kas = $cashBoxes->defaultFor($this->mi->id, 'cash');
    $bank1 = $cashBoxes->defaultFor($this->mi->id, 'bank');
    $bank2 = $cashBoxes->create([
        'unit_id' => $this->mi->id, 'kind' => 'bank', 'name' => 'BSI MI 2',
        'is_active' => true, 'is_default' => false,
    ], $this->admin);

    $inAcc = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Pemasukan MI', 'direction' => 'in']);
    $outAcc = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Belanja MI', 'direction' => 'out']);

    $ledger->record(['unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $inAcc->id, 'amount' => 500_000, 'cash_box_id' => $kas->id, 'description' => 'In kas'], $this->admin);
    $ledger->record(['unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $outAcc->id, 'funding_account_id' => $inAcc->id, 'amount' => 120_000, 'cash_box_id' => $kas->id, 'description' => 'Out kas'], $this->admin);
    $ledger->record(['unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $inAcc->id, 'amount' => 1_000_000, 'cash_box_id' => $bank1->id, 'description' => 'In bank 1'], $this->admin);
    $ledger->record(['unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $inAcc->id, 'amount' => 300_000, 'cash_box_id' => $bank2->id, 'description' => 'In bank 2'], $this->admin);

    $balances = $cashBoxes->balancesByUnit($this->mi->id);
    expect($balances[$kas->id])->toBe(380_000)
        ->and($balances[$bank1->id])->toBe(1_000_000)
        ->and($balances[$bank2->id])->toBe(300_000)
        ->and(array_sum($balances))->toBe(1_680_000);
});

it('membuat akun aset 1-111 untuk rekening baru dan neraca saldo tetap seimbang setelah migrasi', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $ledger = app(CashLedgerService::class);
    $reports = app(LedgerReportService::class);

    $kas = $cashBoxes->defaultFor($this->mi->id, 'cash');
    $bank = $cashBoxes->defaultFor($this->mi->id, 'bank');
    $bsi = $cashBoxes->create([
        'unit_id' => $this->mi->id, 'kind' => 'bank', 'name' => 'BSI Komite MI',
        'is_active' => true, 'is_default' => false,
    ], $this->admin);

    $bsiLedger = LedgerAccount::query()->findOrFail($bsi->ledger_account_id);
    expect($bsiLedger->code)->toBe('1-111')
        ->and($bsiLedger->type)->toBe('asset')
        ->and($bsiLedger->name)->toBe('BSI Komite MI');

    $inAcc = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'Infaq', 'direction' => 'in']);
    $ledger->record(['unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $inAcc->id, 'amount' => 400_000, 'cash_box_id' => $kas->id, 'description' => 'Tunai'], $this->admin);
    $ledger->record(['unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $inAcc->id, 'amount' => 600_000, 'cash_box_id' => $bank->id, 'description' => 'Bank'], $this->admin);
    $ledger->record(['unit_id' => $this->mi->id, 'entry_date' => $this->today, 'cash_account_id' => $inAcc->id, 'amount' => 250_000, 'cash_box_id' => $bsi->id, 'description' => 'BSI'], $this->admin);

    $computed = $reports->compute($this->mi->id, $this->today, $this->today);
    $totalDebit = array_sum(array_column($computed['rows'], 'debit'));
    $totalCredit = array_sum(array_column($computed['rows'], 'credit'));

    expect($totalDebit)->toBe(1_250_000)
        ->and($totalCredit)->toBe(1_250_000)
        ->and($computed['rows'][$kas->ledger_account_id]['debit'])->toBe(400_000)
        ->and($computed['rows'][$bank->ledger_account_id]['debit'])->toBe(600_000)
        ->and($computed['rows'][$bsi->ledger_account_id]['debit'])->toBe(250_000);
});

it('memetakan CashPostingService ke rekening bawaan tunai atau bank sesuai metode pembayaran', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $defaultCash = $cashBoxes->defaultFor($this->mi->id, 'cash');
    $defaultBank = $cashBoxes->defaultFor($this->mi->id, 'bank');

    $student = Student::factory()->create(['unit_id' => $this->mi->id]);
    $fee = FeeType::query()->create(['unit_id' => $this->mi->id, 'name' => 'SPP MI', 'category' => 'spp', 'amount' => 100_000, 'is_active' => true]);

    $inv1 = Invoice::query()->create([
        'student_id' => $student->id, 'fee_type_id' => $fee->id, 'invoice_number' => 'INV-CB-1',
        'description' => 'SPP Juli', 'amount' => 100_000, 'paid_total' => 100_000, 'status' => 'paid', 'due_date' => $this->today,
    ]);
    $inv2 = Invoice::query()->create([
        'student_id' => $student->id, 'fee_type_id' => $fee->id, 'invoice_number' => 'INV-CB-2',
        'description' => 'SPP Agustus', 'amount' => 100_000, 'paid_total' => 100_000, 'status' => 'paid', 'due_date' => $this->today,
    ]);

    $cashPayment = Payment::query()->create([
        'student_id' => $student->id, 'method' => 'cash', 'amount' => 100_000,
        'paid_at' => now(), 'received_by' => $this->admin->id, 'receipt_number' => 'KW-CB-1',
    ]);
    $cashPayment->allocations()->create(['invoice_id' => $inv1->id, 'amount' => 100_000]);

    $onlinePayment = Payment::query()->create([
        'student_id' => $student->id, 'method' => 'midtrans', 'amount' => 100_000,
        'paid_at' => now(), 'received_by' => null, 'receipt_number' => 'KW-CB-2',
    ]);
    $onlinePayment->allocations()->create(['invoice_id' => $inv2->id, 'amount' => 100_000]);

    $posting = app(CashPostingService::class);
    $posting->postPayment($cashPayment);
    $posting->postPayment($onlinePayment);

    $cashEntry = CashEntry::query()->where('source_type', 'payment')->where('source_id', $cashPayment->id)->firstOrFail();
    $onlineEntry = CashEntry::query()->where('source_type', 'payment')->where('source_id', $onlinePayment->id)->firstOrFail();

    expect($cashEntry->cash_box_id)->toBe($defaultCash->id)
        ->and($onlineEntry->cash_box_id)->toBe($defaultBank->id);
});

it('menolak ubah jenis pada rekening bawaan meskipun belum dipakai di Buku Kas', function (): void {
    $service = app(CashBoxService::class);
    $defaultCash = $service->defaultFor($this->mi->id, CashBox::KIND_CASH);

    expect(fn () => $service->update($defaultCash, [
        'kind' => CashBox::KIND_BANK,
        'name' => $defaultCash->name,
        'bank_name' => null,
        'account_number' => null,
        'is_active' => true,
        'is_default' => true,
    ], $this->admin))->toThrow(ValidationException::class);

    expect($defaultCash->fresh()->kind)->toBe(CashBox::KIND_CASH);
});
