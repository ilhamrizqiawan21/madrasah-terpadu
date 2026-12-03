<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role as RoleEnum;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Models\WalletEntry;
use App\Services\Accounting\CashLedgerService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Billing\PaymentReversalService;
use App\Services\Wallet\WalletService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->student = Student::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Aisyah']);
});

test('pembayaran tagihan diposting ke BKU per jenis tagihan dan dibalik saat pembayaran dibatalkan', function (): void {
    $spp = FeeType::factory()->create(['unit_id' => $this->unit->id, 'name' => 'SPP']);
    $book = FeeType::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Buku']);
    $mk = fn (FeeType $f, int $amount, string $desc, string $period) => Invoice::factory()->create([
        'student_id' => $this->student->id, 'fee_type_id' => $f->id, 'amount' => $amount, 'status' => InvoiceStatus::Unpaid,
        'description' => $desc, 'period' => $period,
    ]);
    $a = $mk($spp, 200_000, 'SPP Juli', '2026-07-01');
    $b = $mk($spp, 200_000, 'SPP Agustus', '2026-08-01');
    $c = $mk($book, 150_000, 'Buku paket', '2026-07-01');

    $payment = app(ManualPaymentService::class)->receive($this->treasurer, $this->student, PaymentMethod::Cash, [
        ['invoice_id' => $a->id, 'amount' => 200_000], ['invoice_id' => $b->id, 'amount' => 200_000], ['invoice_id' => $c->id, 'amount' => 50_000],
    ]);

    $entries = CashEntry::query()->where('source_type', 'payment')->where('source_id', $payment->id)->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->sum('amount'))->toBe(450_000)
        ->and($entries->every(fn (CashEntry $e) => $e->cash_box === 'cash' && $e->reference_no === $payment->receipt_number))->toBeTrue();
    $sppAccount = CashAccount::query()->where('system_key', 'fee_'.$spp->id)->sole();
    expect($sppAccount->name)->toBe('Tagihan · SPP')
        ->and(app(CashLedgerService::class)->fundingBalance($sppAccount->id))->toBe(400_000);

    // SPP dipakai bayar listrik, lalu pembayaran dibatalkan: pembalikan tetap jalan, saldo boleh minus.
    $cashBoxId = app(\App\Services\Accounting\CashBoxService::class)->defaultFor($this->unit->id, 'cash')->id;
    $power = CashAccount::query()->create(['unit_id' => $this->unit->id, 'name' => 'Listrik', 'direction' => 'out', 'is_active' => true]);
    app(CashLedgerService::class)->record([
        'unit_id' => $this->unit->id, 'entry_date' => now('Asia/Makassar')->toDateString(), 'cash_account_id' => $power->id,
        'funding_account_id' => $sppAccount->id, 'amount' => 300_000, 'cash_box_id' => $cashBoxId, 'description' => 'Listrik',
    ], $this->treasurer);
    app(PaymentReversalService::class)->reverse($this->treasurer, $payment, 'Salah siswa');

    expect(CashEntry::query()->where('source_type', 'payment')->whereNotNull('reverses_entry_id')->count())->toBe(2)
        ->and(app(CashLedgerService::class)->fundingBalance($sppAccount->id))->toBe(-300_000);
});

test('isi saldo tunai dan online masuk sebagai titipan siswa; batal isi saldo membalik; dana titipan tidak bisa dibelanjakan', function (): void {
    $wallets = app(WalletService::class);
    $cash = $wallets->topUp($this->student, 50_000, 'topup-cash:abc', $this->treasurer, 'Isi saldo tunai');
    $wallets->topUp($this->student, 25_000, 'midtrans:ORDER-1', null, 'Isi saldo online');
    // Idempoten: kunci yang sama tidak memposting dua kali.
    $wallets->topUp($this->student, 25_000, 'midtrans:ORDER-1', null, 'Isi saldo online');

    $posted = CashEntry::query()->where('source_type', 'wallet_topup')->orderBy('id')->get();
    expect($posted)->toHaveCount(2)
        ->and($posted[0]->cash_box)->toBe('cash')->and($posted[0]->recorded_by)->toBe($this->treasurer->id)
        ->and($posted[1]->cash_box)->toBe('bank')->and($posted[1]->recorded_by)->toBeNull();

    $wallets->cancelCashTopUp($cash, $this->treasurer, 'Salah nominal');
    $deposit = CashAccount::query()->where('system_key', CashAccount::SYSTEM_WALLET_DEPOSIT)->sole();
    expect(app(CashLedgerService::class)->fundingBalance($deposit->id))->toBe(25_000)
        ->and(WalletEntry::query()->count())->toBe(3);

    $power = CashAccount::query()->create(['unit_id' => $this->unit->id, 'name' => 'Listrik', 'direction' => 'out', 'is_active' => true]);
    $this->actingAs($this->treasurer)->post(route('admin.cash-book.expense'), [
        'unit_id' => $this->unit->id, 'cash_account_id' => $power->id, 'funding_account_id' => $deposit->id,
        'cash_box_id' => app(\App\Services\Accounting\CashBoxService::class)->defaultFor($this->unit->id, 'cash')->id, 'amount' => 1_000, 'entry_date' => now('Asia/Makassar')->toDateString(), 'description' => 'Listrik',
    ])->assertSessionHasErrors('funding_account_id');
});

test('perintah posting riwayat memposting transaksi lama sekali saja dan melewati yang dibatalkan', function (): void {
    $wallets = app(WalletService::class);
    $kept = $wallets->topUp($this->student, 40_000, 'topup-cash:old1', $this->treasurer);
    $cancelled = $wallets->topUp($this->student, 10_000, 'topup-cash:old2', $this->treasurer);
    $wallets->cancelCashTopUp($cancelled, $this->treasurer, 'Salah');
    // Simulasikan data sebelum fitur posting ada.
    CashEntry::query()->whereNotNull('reverses_entry_id')->delete();
    CashEntry::query()->delete();

    $this->artisan('accounting:post-history')->assertSuccessful();
    $this->artisan('accounting:post-history')->assertSuccessful();

    expect(CashEntry::query()->where('source_type', 'wallet_topup')->pluck('source_id')->all())->toBe([$kept->id]);
});
