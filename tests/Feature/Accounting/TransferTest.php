<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission as PermEnum;
use App\Enums\Role;
use App\Models\CashAccount;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Accounting\LedgerReportService;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->admin->givePermissionTo(PermEnum::CashBookManage->value);

    app(FeatureFlags::class)->update([
        Feature::CashBook->value => true,
    ], $this->admin);

    $this->mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqamah']);
    $this->ra = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqamah']);

    $this->raTreasurer = User::factory()->create();
    $this->raTreasurer->assignRole(Role::Treasurer->value);
    $this->raTreasurer->givePermissionTo(PermEnum::CashBookManage->value);
    StaffProfile::factory()->create(['user_id' => $this->raTreasurer->id, 'unit_id' => $this->ra->id]);

    $this->today = now('Asia/Makassar')->toDateString();

    $cashBoxes = app(CashBoxService::class);
    $this->miCash = $cashBoxes->defaultFor($this->mi->id, CashBox::KIND_CASH);
    $this->miBank = $cashBoxes->defaultFor($this->mi->id, CashBox::KIND_BANK);
    $this->raCash = $cashBoxes->defaultFor($this->ra->id, CashBox::KIND_CASH);

    $this->miIncome = CashAccount::query()->create([
        'unit_id' => $this->mi->id,
        'name' => 'Infaq MI',
        'direction' => CashAccount::IN,
    ]);

    app(CashLedgerService::class)->record([
        'unit_id' => $this->mi->id,
        'entry_date' => $this->today,
        'cash_account_id' => $this->miIncome->id,
        'amount' => 500_000,
        'cash_box_id' => $this->miCash->id,
        'description' => 'Saldo awal kas tunai MI',
    ], $this->admin);
});

it('mencatat mutasi antar rekening sebagai dua entri transfer tanpa mengubah laba rugi dan neraca tetap seimbang', function (): void {
    $ledger = app(CashLedgerService::class);
    $reports = app(LedgerReportService::class);

    $plBefore = $reports->profitLoss($this->mi->id, $this->today, $this->today);
    $bsBefore = $reports->balanceSheet($this->mi->id, $this->today);

    $pair = $ledger->transfer(
        $this->miCash,
        $this->miBank,
        200_000,
        $this->today,
        'Setor kas tunai ke bank',
        $this->admin,
        'TRF-001',
    );

    expect($pair['out']->source_type)->toBe('transfer')
        ->and($pair['out']->direction)->toBe(CashAccount::OUT)
        ->and($pair['out']->cash_box_id)->toBe($this->miCash->id)
        ->and($pair['in']->source_type)->toBe('transfer')
        ->and($pair['in']->direction)->toBe(CashAccount::IN)
        ->and($pair['in']->cash_box_id)->toBe($this->miBank->id)
        ->and($pair['in']->source_id)->toBe($pair['out']->id)
        ->and($ledger->cashBoxBalance($this->miCash->id))->toBe(300_000)
        ->and($ledger->cashBoxBalance($this->miBank->id))->toBe(200_000);

    $plAfter = $reports->profitLoss($this->mi->id, $this->today, $this->today);
    $bsAfter = $reports->balanceSheet($this->mi->id, $this->today);

    expect($plAfter['total_income'])->toBe($plBefore['total_income'])
        ->and($plAfter['total_expense'])->toBe($plBefore['total_expense'])
        ->and($plAfter['net'])->toBe($plBefore['net'])
        ->and($bsAfter['total_assets'])->toBe($bsBefore['total_assets'])
        ->and($bsAfter['difference'])->toBe(0);
})->group('mysql');

it('menolak mutasi bila saldo rekening asal kurang, rekening sama, atau lintas unit', function (): void {
    $ledger = app(CashLedgerService::class);

    expect(fn () => $ledger->transfer($this->miCash, $this->miBank, 600_000, $this->today, 'Lebih dari saldo', $this->admin))
        ->toThrow(ValidationException::class, 'Saldo rekening');

    expect(fn () => $ledger->transfer($this->miCash, $this->miCash, 100_000, $this->today, 'Rekening sama', $this->admin))
        ->toThrow(ValidationException::class, 'berbeda');

    expect(fn () => $ledger->transfer($this->miCash, $this->raCash, 100_000, $this->today, 'Lintas unit', $this->admin))
        ->toThrow(ValidationException::class, 'unit yang sama');

    expect($ledger->cashBoxBalance($this->miCash->id))->toBe(500_000)
        ->and($ledger->cashBoxBalance($this->miBank->id))->toBe(0);
})->group('mysql');

it('membatalkan mutasi dengan dua entri pembalik sekaligus dan menolak batal bila saldo tujuan sudah terpakai', function (): void {
    $ledger = app(CashLedgerService::class);

    $pair = $ledger->transfer($this->miCash, $this->miBank, 300_000, $this->today, 'Setor ke bank', $this->admin);

    $reversal = $ledger->reverse($pair['out'], 'Salah rekening tujuan', $this->admin);

    expect($reversal->reverses_entry_id)->toBe($pair['out']->id)
        ->and(CashEntry::query()->where('reverses_entry_id', $pair['in']->id)->exists())->toBeTrue()
        ->and($ledger->cashBoxBalance($this->miCash->id))->toBe(500_000)
        ->and($ledger->cashBoxBalance($this->miBank->id))->toBe(0);

    // Tidak bisa dibatalkan dua kali dari entri pasangannya.
    expect(fn () => $ledger->reverse($pair['in'], 'Batal ulang', $this->admin))
        ->toThrow(ValidationException::class);

    // Mutasi baru lalu saldo tujuan dibelanjakan -> batal mutasi harus ditolak agar tidak minus.
    $pair2 = $ledger->transfer($this->miCash, $this->miBank, 250_000, $this->today, 'Setor kedua', $this->admin);
    $expenseAcc = CashAccount::query()->create(['unit_id' => $this->mi->id, 'name' => 'ATK MI', 'direction' => CashAccount::OUT]);
    $ledger->record([
        'unit_id' => $this->mi->id,
        'entry_date' => $this->today,
        'cash_account_id' => $expenseAcc->id,
        'funding_account_id' => $this->miIncome->id,
        'amount' => 100_000,
        'cash_box_id' => $this->miBank->id,
        'description' => 'Belanja ATK dari bank',
    ], $this->admin);

    expect(fn () => $ledger->reverse($pair2['in'], 'Batal setelah terpakai', $this->admin))
        ->toThrow(ValidationException::class, 'tidak cukup untuk membatalkan mutasi');
})->group('mysql');

it('menolak mutasi kedua yang membuat saldo asal minus (berurutan; uji balapan dua koneksi masih terbuka)', function (): void {
    $ledger = app(CashLedgerService::class);

    $ledger->transfer($this->miCash, $this->miBank, 350_000, $this->today, 'Mutasi pertama', $this->admin);

    expect(fn () => $ledger->transfer($this->miCash, $this->miBank, 200_000, $this->today, 'Mutasi kedua', $this->admin))
        ->toThrow(ValidationException::class, 'Saldo rekening');

    expect($ledger->cashBoxBalance($this->miCash->id))->toBe(150_000)
        ->and($ledger->cashBoxBalance($this->miBank->id))->toBe(350_000);
})->group('mysql');

it('melayani endpoint pindah dana di Buku Kas dan menolak akses lintas unit', function (): void {
    $this->actingAs($this->raTreasurer)
        ->post(route('admin.cash-book.transfer'), [
            'unit_id' => $this->mi->id,
            'from_cash_box_id' => $this->miCash->id,
            'to_cash_box_id' => $this->miBank->id,
            'amount' => 100_000,
            'entry_date' => $this->today,
            'note' => 'Coba lintas unit',
        ])
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->post(route('admin.cash-book.transfer'), [
            'unit_id' => $this->mi->id,
            'from_cash_box_id' => $this->miCash->id,
            'to_cash_box_id' => $this->miBank->id,
            'amount' => 125_000,
            'entry_date' => $this->today,
            'reference_no' => 'TRF-HTTP-1',
            'note' => 'Setoran tunai ke bank',
        ])
        ->assertRedirect();

    expect(app(CashLedgerService::class)->cashBoxBalance($this->miCash->id))->toBe(375_000)
        ->and(app(CashLedgerService::class)->cashBoxBalance($this->miBank->id))->toBe(125_000);
})->group('mysql');
