<?php

declare(strict_types=1);

use App\Domain\Payments\MidtransChannel;
use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Permission as PermEnum;
use App\Enums\Role;
use App\Enums\WalletEntryType;
use App\Models\AcademicYear;
use App\Models\CashBox;
use App\Models\CashBoxChannel;
use App\Models\CashEntry;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderItem;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashPostingService;
use App\Services\Features\FeatureFlags;
use App\Services\Payments\MidtransNotificationProcessor;
use App\Services\Ppdb\PpdbService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    config([
        'services.midtrans.server_key' => 'SB-Mid-server-CHANNEL-UJI',
        'services.midtrans.is_production' => false,
    ]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->admin->givePermissionTo(PermEnum::CashBookManage->value);

    app(FeatureFlags::class)->update([
        Feature::Billing->value => true,
        Feature::Midtrans->value => true,
        Feature::Wallet->value => true,
        Feature::CashBook->value => true,
    ], $this->admin);

    $this->mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqamah']);
    $this->ra = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqamah']);

    $this->raTreasurer = User::factory()->create();
    $this->raTreasurer->assignRole(Role::Treasurer->value);
    $this->raTreasurer->givePermissionTo(PermEnum::CashBookManage->value);
    StaffProfile::query()->create(['user_id' => $this->raTreasurer->id, 'unit_id' => $this->ra->id]);

    $this->student = Student::factory()->create(['unit_id' => $this->mi->id]);
    $this->guardianUser = User::factory()->create();
    $this->guardianUser->assignRole(Role::Guardian->value);
    $this->guardian = Guardian::factory()->create(['user_id' => $this->guardianUser->id]);
    $this->guardian->students()->attach($this->student->id, ['relation' => 'ibu', 'is_primary' => true]);

    $this->feeType = FeeType::factory()->create(['unit_id' => $this->mi->id, 'name' => 'SPP MI']);
});

/**
 * @param  array<string, mixed>  $statusPayload
 */
function createPaidOrderAndReconcile(
    Unit $unit,
    Student $student,
    Guardian $guardian,
    FeeType $feeType,
    string $orderCode,
    array $statusPayload,
): array {
    $invoice = Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $feeType->id,
        'description' => "SPP {$orderCode}",
        'period' => null,
        'amount' => 150_000,
        'status' => InvoiceStatus::Unpaid,
    ]);

    $order = PaymentOrder::query()->create([
        'order_id' => $orderCode,
        'purpose' => PaymentOrderPurpose::Invoices,
        'student_id' => $student->id,
        'guardian_id' => $guardian->id,
        'gross_amount' => 150_000,
        'status' => PaymentOrderStatus::Pending,
        'snap_token' => 'tok-'.$orderCode,
        'expires_at' => now()->addDay(),
    ]);

    PaymentOrderItem::query()->create([
        'payment_order_id' => $order->id,
        'invoice_id' => $invoice->id,
        'description' => "SPP {$orderCode}",
        'amount' => 150_000,
    ]);

    Http::fake([
        "https://api.sandbox.midtrans.com/v2/{$orderCode}/status" => Http::response(array_merge([
            'status_code' => '200',
            'transaction_id' => 'trx-'.$orderCode,
            'transaction_status' => 'settlement',
            'gross_amount' => '150000.00',
        ], $statusPayload), 200),
    ]);

    $result = app(MidtransNotificationProcessor::class)->reconcile($order);

    return [$order->fresh(), $invoice->fresh(), $result];
}

it('mengekstrak kanal dari semua jenis notifikasi sandbox Midtrans dan kanal tak dikenal', function (array $payload, string $expectedChannel): void {
    expect(MidtransChannel::fromStatus($payload))->toBe($expectedChannel);
})->with([
    'BCA VA' => [['payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bca', 'va_number' => '123456']]], 'bca_va'],
    'BNI VA' => [['payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bni', 'va_number' => '789012']]], 'bni_va'],
    'Permata langsung' => [['payment_type' => 'permata', 'permata_va_number' => '999000'], 'permata_va'],
    'Permata via bank_transfer' => [['payment_type' => 'bank_transfer', 'permata_va_number' => '999000'], 'permata_va'],
    'QRIS' => [['payment_type' => 'qris'], 'qris'],
    'GoPay (e-wallet)' => [['payment_type' => 'gopay'], 'gopay'],
    'ShopeePay (e-wallet)' => [['payment_type' => 'shopeepay'], 'shopeepay'],
    'Kanal tak dikenal' => [['payment_type' => 'kredivo_baru'], 'kredivo_baru'],
]);

it('menyimpan payments.channel dari Get Status, memetakan ke rekening aturan atau bawaan, dan idempoten saat notifikasi ganda', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $defaultBank = $cashBoxes->defaultFor($this->mi->id, CashBox::KIND_BANK);
    $bsiBcaBox = $cashBoxes->create([
        'unit_id' => $this->mi->id,
        'kind' => CashBox::KIND_BANK,
        'name' => 'Bank BCA Penampung MI',
        'bank_name' => 'BCA',
        'account_number' => '11223344',
        'is_active' => true,
        'is_default' => false,
    ], $this->admin);

    $cashBoxes->setChannelRule($this->mi->id, 'bca_va', $bsiBcaBox->id, $this->admin);

    // 1. BCA VA sudah dipetakan -> masuk ke Bank BCA Penampung MI.
    [$orderBca, , $resBca] = createPaidOrderAndReconcile(
        $this->mi,
        $this->student,
        $this->guardian,
        $this->feeType,
        'INV-BCA-01',
        ['payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bca', 'va_number' => '12345']]],
    );

    expect($resBca)->toBe('paid');
    $paymentBca = Payment::query()->where('payment_order_id', $orderBca->id)->firstOrFail();
    $entryBca = CashEntry::query()->where('source_type', 'payment')->where('source_id', $paymentBca->id)->firstOrFail();
    expect($paymentBca->channel)->toBe('bca_va')
        ->and($entryBca->cash_box_id)->toBe($bsiBcaBox->id);

    // Idempotensi notifikasi ganda: tidak membuat Payment atau CashEntry baru.
    $dupResult = app(MidtransNotificationProcessor::class)->reconcile($orderBca);
    expect($dupResult)->toBe('duplicate')
        ->and(Payment::query()->where('payment_order_id', $orderBca->id)->count())->toBe(1)
        ->and(CashEntry::query()->where('source_type', 'payment')->where('source_id', $paymentBca->id)->count())->toBe(1);

    // 2. QRIS & kanal tak dikenal belum dipetakan -> jatuh ke rekening bank bawaan unit & muncul di unmappedChannels.
    [$orderQris, , $resQris] = createPaidOrderAndReconcile(
        $this->mi,
        $this->student,
        $this->guardian,
        $this->feeType,
        'INV-QRIS-01',
        ['payment_type' => 'qris'],
    );
    [$orderUnknown, , $resUnknown] = createPaidOrderAndReconcile(
        $this->mi,
        $this->student,
        $this->guardian,
        $this->feeType,
        'INV-UNK-01',
        ['payment_type' => 'kanal_baru_uji'],
    );

    expect($resQris)->toBe('paid')
        ->and($resUnknown)->toBe('paid');

    $paymentQris = Payment::query()->where('payment_order_id', $orderQris->id)->firstOrFail();
    $paymentUnknown = Payment::query()->where('payment_order_id', $orderUnknown->id)->firstOrFail();

    expect($paymentQris->channel)->toBe('qris')
        ->and(CashEntry::query()->where('source_type', 'payment')->where('source_id', $paymentQris->id)->value('cash_box_id'))->toBe($defaultBank->id)
        ->and($paymentUnknown->channel)->toBe('kanal_baru_uji')
        ->and(CashEntry::query()->where('source_type', 'payment')->where('source_id', $paymentUnknown->id)->value('cash_box_id'))->toBe($defaultBank->id);

    $unmapped = collect($cashBoxes->detectedUnmappedChannels($this->mi->id))->pluck('channel')->all();
    expect($unmapped)->toContain('qris', 'kanal_baru_uji')
        ->not->toContain('bca_va');

    // 3. Mengubah aturan hanya berlaku untuk pembayaran berikutnya (entri lama tidak berubah).
    $qrisBox = $cashBoxes->create([
        'unit_id' => $this->mi->id,
        'kind' => CashBox::KIND_BANK,
        'name' => 'Bank QRIS MI',
        'bank_name' => 'BSI',
        'is_active' => true,
        'is_default' => false,
    ], $this->admin);
    $cashBoxes->setChannelRule($this->mi->id, 'qris', $qrisBox->id, $this->admin);

    expect(CashEntry::query()->where('source_type', 'payment')->where('source_id', $paymentQris->id)->value('cash_box_id'))
        ->toBe($defaultBank->id);

    [$orderQris2] = createPaidOrderAndReconcile(
        $this->mi,
        $this->student,
        $this->guardian,
        $this->feeType,
        'INV-QRIS-02',
        ['payment_type' => 'qris'],
    );
    $paymentQris2 = Payment::query()->where('payment_order_id', $orderQris2->id)->firstOrFail();
    expect(CashEntry::query()->where('source_type', 'payment')->where('source_id', $paymentQris2->id)->value('cash_box_id'))
        ->toBe($qrisBox->id);
});

it('mengarahkan pembayaran tunai ke Kas Tunai dan transfer manual ke rekening bawaan unit', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $cashDefault = $cashBoxes->defaultFor($this->mi->id, CashBox::KIND_CASH);
    $bankDefault = $cashBoxes->defaultFor($this->mi->id, CashBox::KIND_BANK);
    $posting = app(CashPostingService::class);

    $invCash = Invoice::factory()->create([
        'student_id' => $this->student->id,
        'fee_type_id' => $this->feeType->id,
        'amount' => 100_000,
        'status' => InvoiceStatus::Unpaid,
    ]);
    $payCash = Payment::query()->create([
        'student_id' => $this->student->id,
        'method' => PaymentMethod::Cash,
        'amount' => 100_000,
        'paid_at' => now(),
        'received_by' => $this->admin->id,
        'receipt_number' => 'KWT-CASH-1',
        'created_at' => now(),
    ]);
    PaymentAllocation::query()->create(['payment_id' => $payCash->id, 'invoice_id' => $invCash->id, 'amount' => 100_000]);
    $posting->postPayment($payCash);

    $invTransfer = Invoice::factory()->create([
        'period' => now()->startOfMonth()->subMonth()->toDateString(),
        'student_id' => $this->student->id,
        'fee_type_id' => $this->feeType->id,
        'amount' => 100_000,
        'status' => InvoiceStatus::Unpaid,
    ]);
    $payTransfer = Payment::query()->create([
        'student_id' => $this->student->id,
        'method' => PaymentMethod::Transfer,
        'amount' => 100_000,
        'paid_at' => now(),
        'received_by' => $this->admin->id,
        'receipt_number' => 'KWT-TRF-1',
        'created_at' => now(),
    ]);
    PaymentAllocation::query()->create(['payment_id' => $payTransfer->id, 'invoice_id' => $invTransfer->id, 'amount' => 100_000]);
    $posting->postPayment($payTransfer);

    expect(CashEntry::query()->where('source_type', 'payment')->where('source_id', $payCash->id)->value('cash_box_id'))
        ->toBe($cashDefault->id)
        ->and(CashEntry::query()->where('source_type', 'payment')->where('source_id', $payTransfer->id)->value('cash_box_id'))
        ->toBe($bankDefault->id);
});

it('mengarahkan top-up dompet dan biaya PPDB online berdasarkan aturan kanal Midtrans', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $bniBox = $cashBoxes->create([
        'unit_id' => $this->mi->id,
        'kind' => CashBox::KIND_BANK,
        'name' => 'Bank BNI MI',
        'bank_name' => 'BNI',
        'is_active' => true,
        'is_default' => false,
    ], $this->admin);
    $cashBoxes->setChannelRule($this->mi->id, 'bni_va', $bniBox->id, $this->admin);

    // Top-up dompet
    $wallet = Wallet::query()->create(['student_id' => $this->student->id, 'balance' => 50_000]);
    $topupOrder = PaymentOrder::query()->create([
        'order_id' => 'TOPUP-BNI-01',
        'purpose' => PaymentOrderPurpose::WalletTopup,
        'student_id' => $this->student->id,
        'guardian_id' => $this->guardian->id,
        'gross_amount' => 50_000,
        'status' => PaymentOrderStatus::Paid,
        'paid_at' => now(),
        'last_status_payload' => ['payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bni', 'va_number' => '555']]],
        'snap_token' => 'tok-topup',
        'expires_at' => now()->addDay(),
    ]);
    $walletEntry = WalletEntry::query()->create([
        'wallet_id' => $wallet->id,
        'type' => WalletEntryType::Topup,
        'amount' => 50_000,
        'balance_after' => 50_000,
        'reference_type' => PaymentOrder::class,
        'reference_id' => $topupOrder->id,
        'description' => 'Isi saldo Midtrans',
        'idempotency_key' => 'topup-midtrans:'.$topupOrder->id,
        'created_at' => now(),
    ]);
    app(CashPostingService::class)->postTopUp($walletEntry);

    expect(CashEntry::query()->where('source_type', 'wallet_topup')->where('source_id', $walletEntry->id)->value('cash_box_id'))
        ->toBe($bniBox->id);

    // Biaya PPDB
    $wave = PpdbWave::query()->create([
        'unit_id' => $this->mi->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2099-07-13'])->id,
        'name' => 'Gelombang 1',
        'form_fee' => 200_000,
        'quota' => 20,
        'is_active' => true,
    ]);
    $applicant = PpdbApplicant::query()->create([
        'unit_id' => $this->mi->id,
        'ppdb_wave_id' => $wave->id,
        'registration_number' => 'PPDB-MI-001',
        'name' => 'Calon Santri',
        'gender' => 'L',
        'guardian_name' => 'Wali Calon',
        'guardian_phone' => '081234567890',
        'guardian_type' => 'other',
    ]);
    $ppdbOrder = PaymentOrder::query()->create([
        'order_id' => 'PPDB-BNI-01',
        'purpose' => PaymentOrderPurpose::PpdbFee,
        'ppdb_applicant_id' => $applicant->id,
        'student_id' => null,
        'guardian_id' => null,
        'gross_amount' => 200_000,
        'status' => PaymentOrderStatus::Paid,
        'paid_at' => now(),
        'last_status_payload' => ['payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bni', 'va_number' => '555']]],
        'snap_token' => 'tok-ppdb',
        'expires_at' => now()->addDay(),
    ]);
    app(PpdbService::class)->payByGateway($applicant, $ppdbOrder);

    expect(CashEntry::query()->where('source_type', PpdbService::SOURCE)->where('reference_no', 'PPDB-BNI-01')->value('cash_box_id'))
        ->toBe($bniBox->id);
});

it('menampilkan kanal terdeteksi di halaman Rekening Kas, menyimpan/menghapus aturan, dan menegakkan cakupan unit', function (): void {
    $cashBoxes = app(CashBoxService::class);
    $miBank = $cashBoxes->defaultFor($this->mi->id, CashBox::KIND_BANK);
    $raBank = $cashBoxes->defaultFor($this->ra->id, CashBox::KIND_BANK);

    Payment::query()->create([
        'student_id' => $this->student->id,
        'method' => PaymentMethod::Midtrans,
        'channel' => 'gopay',
        'amount' => 75_000,
        'paid_at' => now(),
        'receipt_number' => 'KWT-GOPAY-1',
        'created_at' => now(),
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.cash-boxes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/accounting/cash-boxes')
            ->has('unmappedChannels', 1)
            ->where('unmappedChannels.0.channel', 'gopay')
            ->where('unmappedChannels.0.tx_count', 1)
        );

    // Bendahara RA tidak boleh menyimpan aturan untuk MI atau memakai rekening MI.
    $this->actingAs($this->raTreasurer)
        ->post(route('admin.cash-boxes.channels.save'), [
            'unit_id' => $this->mi->id,
            'channel' => 'gopay',
            'cash_box_id' => $miBank->id,
        ])
        ->assertForbidden();

    $this->actingAs($this->raTreasurer)
        ->post(route('admin.cash-boxes.channels.save'), [
            'unit_id' => $this->ra->id,
            'channel' => 'gopay',
            'cash_box_id' => $miBank->id,
        ])
        ->assertSessionHasErrors('cash_box_id');

    // Admin menyimpan aturan untuk MI -> hilang dari unmappedChannels.
    $this->actingAs($this->admin)
        ->post(route('admin.cash-boxes.channels.save'), [
            'unit_id' => $this->mi->id,
            'channel' => 'gopay',
            'cash_box_id' => $miBank->id,
        ])
        ->assertRedirect();

    $rule = CashBoxChannel::query()->where('unit_id', $this->mi->id)->where('channel', 'gopay')->firstOrFail();

    expect($cashBoxes->detectedUnmappedChannels($this->mi->id))->toBe([]);

    // Bendahara RA tidak boleh menghapus aturan MI.
    $this->actingAs($this->raTreasurer)
        ->delete(route('admin.cash-boxes.channels.destroy', $rule))
        ->assertForbidden();

    // Admin menghapus aturan MI.
    $this->actingAs($this->admin)
        ->delete(route('admin.cash-boxes.channels.destroy', $rule))
        ->assertRedirect();

    expect(CashBoxChannel::query()->whereKey($rule->id)->exists())->toBeFalse();
});
