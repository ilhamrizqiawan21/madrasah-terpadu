<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\PaymentReviewReason;
use App\Enums\Role as RoleEnum;
use App\Enums\TransferProofStatus;
use App\Enums\WalletEntryType;
use App\Exceptions\Payments\MidtransUnavailableException;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderItem;
use App\Models\Student;
use App\Models\TransferProof;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Notifications\InvoicePaidNotification;
use App\Notifications\PaymentReviewRequiredNotification;
use App\Notifications\WalletTopupNotification;
use App\Services\Billing\ManualPaymentService;
use App\Services\Features\FeatureFlags;
use App\Services\Payments\MidtransNotificationProcessor;
use App\Services\Payments\PaymentReconciliationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

const WEBHOOK_SERVER_KEY = 'SB-Mid-server-WEBHOOK-UJI';

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    config([
        'services.midtrans.server_key' => WEBHOOK_SERVER_KEY,
        'services.midtrans.is_production' => false,
    ]);

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([
        Feature::Billing->value => true,
        Feature::Midtrans->value => true,
        Feature::Wallet->value => true,
    ], $admin);

    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);

    $unit = Unit::factory()->create(['code' => 'MI']);
    $this->child = Student::factory()->create(['unit_id' => $unit->id]);

    $this->guardianUser = User::factory()->create();
    $this->guardianUser->assignRole(RoleEnum::Guardian->value);
    $this->guardian = Guardian::factory()->create(['user_id' => $this->guardianUser->id]);
    $this->guardian->students()->attach($this->child->id, ['relation' => 'ibu', 'is_primary' => true]);

    $this->invoice = Invoice::factory()->create([
        'student_id' => $this->child->id,
        'fee_type_id' => FeeType::factory()->create(['unit_id' => $unit->id])->id,
        'description' => 'SPP November 2026',
        'amount' => 150_000,
        'status' => InvoiceStatus::Unpaid,
    ]);

    $this->order = PaymentOrder::query()->create([
        'order_id' => 'INV-01JWEBHOOKUJI',
        'purpose' => PaymentOrderPurpose::Invoices,
        'student_id' => $this->child->id,
        'guardian_id' => $this->guardian->id,
        'gross_amount' => 150_000,
        'status' => PaymentOrderStatus::Pending,
        'snap_token' => 'tok',
        'expires_at' => now()->addDay(),
    ]);
    PaymentOrderItem::query()->create([
        'payment_order_id' => $this->order->id,
        'invoice_id' => $this->invoice->id,
        'description' => 'SPP November 2026',
        'amount' => 150_000,
    ]);
});

/**
 * @return array<string, string>
 */
function webhookBody(string $orderId, string $status = 'settlement', string $gross = '150000.00', string $statusCode = '200', string $key = WEBHOOK_SERVER_KEY): array
{
    return [
        'order_id' => $orderId,
        'status_code' => $statusCode,
        'gross_amount' => $gross,
        'transaction_status' => $status,
        'signature_key' => hash('sha512', $orderId.$statusCode.$gross.$key),
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function midtransStatusBody(string $status, string $gross = '150000.00', array $overrides = []): array
{
    return array_merge([
        'status_code' => '200',
        'transaction_id' => 'trx-123',
        'transaction_status' => $status,
        'gross_amount' => $gross,
        'payment_type' => 'qris',
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function fakeMidtransStatus(string $status, string $gross = '150000.00', array $overrides = []): void
{
    Http::fake([
        'api.sandbox.midtrans.com/v2/*' => Http::response(midtransStatusBody($status, $gross, $overrides)),
    ]);
}

test('settlement valid melunasi tagihan, membuat kuitansi, dan memberi tahu wali (§6 no. 1)', function (): void {
    fakeMidtransStatus('settlement');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))
        ->assertOk()
        ->assertJson(['status' => 'ok']);

    $order = $this->order->fresh();
    expect($order->status)->toBe(PaymentOrderStatus::Paid)
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->payment_type)->toBe('qris')
        ->and($order->midtrans_transaction_id)->toBe('trx-123')
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($this->invoice->fresh()->paid_total)->toBe(150_000);

    $payment = Payment::query()->sole();
    expect($payment->method)->toBe(PaymentMethod::Midtrans)
        ->and($payment->payment_order_id)->toBe($order->id)
        ->and($payment->received_by)->toBeNull()
        ->and($payment->receipt_number)->toStartWith('KW-')
        ->and($payment->allocations()->sole()->amount)->toBe(150_000);

    $notification = PaymentNotification::query()->sole();
    expect($notification->signature_valid)->toBeTrue()
        ->and($notification->process_result)->toBe('paid')
        ->and($notification->processed_at)->not->toBeNull();

    Notification::assertSentTo($this->guardianUser, InvoicePaidNotification::class);
    $this->assertDatabaseHas('audit_logs', ['action' => 'payment_order.paid', 'subject_id' => $order->id]);
});

test('Signature Secret Key yang berbeda dari Server Key dipakai memeriksa webhook, Get Status tetap memakai Server Key', function (): void {
    config(['services.midtrans.signature_key' => 'KUNCI-TANDA-TANGAN-UJI']);
    fakeMidtransStatus('settlement');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI', key: 'KUNCI-TANDA-TANGAN-UJI'))
        ->assertOk()
        ->assertJson(['status' => 'ok']);

    expect(PaymentNotification::query()->sole()->signature_valid)->toBeTrue()
        ->and($this->order->fresh()->status)->toBe(PaymentOrderStatus::Paid);
    Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode(WEBHOOK_SERVER_KEY.':')));
});

test('webhook bertanda tangan Server Key dianggap tidak valid setelah Signature Secret Key dipasang', function (): void {
    config(['services.midtrans.signature_key' => 'KUNCI-TANDA-TANGAN-UJI']);
    fakeMidtransStatus('pending');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertJson(['status' => 'confirming']);

    expect(PaymentNotification::query()->sole()->signature_valid)->toBeFalse();
});

test('Signature Secret Key kosong kembali memakai Server Key', function (): void {
    config(['services.midtrans.signature_key' => '']);
    fakeMidtransStatus('pending');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertJson(['status' => 'ok']);

    expect(PaymentNotification::query()->sole()->signature_valid)->toBeTrue();
});

test('pelunasan yang datang beberapa detik setelah notifikasi pending langsung diproses bila tanda tangan valid', function (): void {
    config(['services.midtrans.signature_key' => 'KUNCI-TANDA-TANGAN-UJI']);
    Http::fake(['api.sandbox.midtrans.com/v2/*' => Http::sequence()
        ->push(midtransStatusBody('pending'))
        ->push(midtransStatusBody('settlement'))]);

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI', 'pending', '150000.00', '201', 'KUNCI-TANDA-TANGAN-UJI'))->assertOk();
    $this->travel(5)->seconds();
    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI', key: 'KUNCI-TANDA-TANGAN-UJI'))->assertOk();

    expect($this->order->fresh()->status)->toBe(PaymentOrderStatus::Paid);
});

test('webhook yang sama dua kali hanya membuat satu pembayaran (§6 no. 2–3)', function (): void {
    fakeMidtransStatus('settlement');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertOk();
    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertOk();

    expect(Payment::query()->count())->toBe(1)
        ->and($this->invoice->fresh()->paid_total)->toBe(150_000)
        ->and(PaymentNotification::query()->orderBy('id')->pluck('process_result')->all())->toBe(['paid', 'duplicate']);
})->group('mysql');

test('signature salah untuk order tak dikenal ditolak 403 tanpa panggilan ke Midtrans (§6 no. 4, ADR-046)', function (): void {
    Http::fake();
    $body = webhookBody('INV-TIDAK-ADA');
    $body['signature_key'] = str_repeat('a', 128);

    $this->postJson(route('webhooks.midtrans'), $body)->assertForbidden();

    expect(Payment::query()->count())->toBe(0)
        ->and(PaymentNotification::query()->sole()->signature_valid)->toBeFalse();
    Http::assertNothingSent();
});

test('signature salah untuk order pending tetap dikonfirmasi lewat Get Status dan melunasi (ADR-046)', function (): void {
    fakeMidtransStatus('settlement');
    $body = webhookBody('INV-01JWEBHOOKUJI');
    $body['signature_key'] = str_repeat('a', 128);

    $this->postJson(route('webhooks.midtrans'), $body)->assertOk()->assertJson(['status' => 'confirming']);

    expect($this->order->fresh()->status)->toBe(PaymentOrderStatus::Paid)
        ->and(PaymentNotification::query()->sole()->signature_valid)->toBeFalse();
});

test('signature salah dengan isi palsu tidak melunasi bila Get Status masih pending (ADR-046)', function (): void {
    fakeMidtransStatus('pending');
    $body = webhookBody('INV-01JWEBHOOKUJI', 'settlement');
    $body['signature_key'] = str_repeat('a', 128);

    $this->postJson(route('webhooks.midtrans'), $body)->assertOk();

    expect($this->order->fresh()->status)->toBe(PaymentOrderStatus::Pending)
        ->and(Payment::query()->count())->toBe(0);
});

test('signature salah dibatasi sekali per order per 30 detik dan order yang sudah lunas ditolak (ADR-046)', function (): void {
    fakeMidtransStatus('pending');
    $body = webhookBody('INV-01JWEBHOOKUJI');
    $body['signature_key'] = str_repeat('a', 128);

    $this->postJson(route('webhooks.midtrans'), $body)->assertOk();
    $this->postJson(route('webhooks.midtrans'), $body)->assertForbidden();
    Http::assertSentCount(1);

    $this->order->forceFill(['status' => PaymentOrderStatus::Paid])->save();
    $this->travel(31)->seconds();
    $this->postJson(route('webhooks.midtrans'), $body)->assertForbidden();
    Http::assertSentCount(1);
});

test('signature benar tetapi Get Status masih pending tidak melunasi (§6 no. 5)', function (): void {
    fakeMidtransStatus('pending');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertOk();

    expect($this->order->fresh()->status)->toBe(PaymentOrderStatus::Pending)
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Unpaid)
        ->and(PaymentNotification::query()->sole()->process_result)->toBe('pending');
});

test('nominal berbeda ditandai amount_mismatch tanpa melunasi dan bendahara diberi tahu (§6 no. 6)', function (): void {
    fakeMidtransStatus('settlement', '15000.00');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertOk();

    $order = $this->order->fresh();
    expect($order->status)->toBe(PaymentOrderStatus::Pending)
        ->and($order->review_reason)->toBe(PaymentReviewReason::AmountMismatch)
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Unpaid)
        ->and(Payment::query()->count())->toBe(0)
        ->and(PaymentNotification::query()->sole()->process_result)->toBe('amount_mismatch');

    Notification::assertSentTo($this->treasurer, PaymentReviewRequiredNotification::class);
});

test('biaya transaksi yang dibebankan ke pembayar tetap melunasi sebesar nominal order', function (): void {
    fakeMidtransStatus('settlement', '150906.00', ['metadata' => ['extra_info' => ['gross_amount_info' => [
        'original_amount' => '150000',
        'gross_amount' => '150906',
        'customer_imposed_payment_fee' => '906',
        'customer_imposed_fee_percentage' => '100.00',
    ]]]]);

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI', 'settlement', '150906.00'))->assertOk();

    $order = $this->order->fresh();
    expect($order->status)->toBe(PaymentOrderStatus::Paid)
        ->and($order->review_reason)->toBeNull()
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($this->invoice->fresh()->paid_total)->toBe(150_000)
        ->and(Payment::query()->sole()->amount)->toBe(150_000)
        ->and(PaymentNotification::query()->sole()->process_result)->toBe('paid');
});

test('order yang sempat ditahan amount_mismatch karena biaya pembayar lunas saat dicocokkan ulang', function (): void {
    $this->order->forceFill(['review_reason' => PaymentReviewReason::AmountMismatch])->save();
    fakeMidtransStatus('settlement', '150906.00', ['metadata' => ['extra_info' => ['gross_amount_info' => [
        'original_amount' => '150000',
        'customer_imposed_payment_fee' => '906',
    ]]]]);

    app(PaymentReconciliationService::class)->reconcileOrder($this->order);

    $order = $this->order->fresh();
    expect($order->status)->toBe(PaymentOrderStatus::Paid)
        ->and($order->review_reason)->toBe(PaymentReviewReason::AmountMismatch)
        ->and($order->reviewed_at)->not->toBeNull()
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

test('expire menandai order kedaluwarsa sehingga tagihan bebas diorder lagi (§6 no. 7)', function (): void {
    fakeMidtransStatus('expire');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI', 'expire', '150000.00', '407'))->assertOk();

    expect($this->order->fresh()->status)->toBe(PaymentOrderStatus::Expired);

    $busy = PaymentOrderItem::query()
        ->where('invoice_id', $this->invoice->id)
        ->whereHas('order', fn ($q) => $q->where('status', PaymentOrderStatus::Pending->value))
        ->exists();
    expect($busy)->toBeFalse();
});

test('settlement yang datang setelah expire tetap melunasi (§6 no. 8)', function (): void {
    $this->order->forceFill(['status' => PaymentOrderStatus::Expired, 'expires_at' => now()->subHour()])->save();
    fakeMidtransStatus('settlement');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertOk();

    expect($this->order->fresh()->status)->toBe(PaymentOrderStatus::Paid)
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

test('order tidak dikenal dicatat dan dijawab 200 tanpa perubahan (§6 no. 9)', function (): void {
    Http::fake();

    $this->postJson(route('webhooks.midtrans'), webhookBody('ORDER-APLIKASI-LAMA-1'))->assertOk();

    expect(PaymentNotification::query()->sole()->process_result)->toBe('unknown_order')
        ->and($this->order->fresh()->status)->toBe(PaymentOrderStatus::Pending);
    Http::assertNothingSent();
});

test('tagihan yang sudah dilunasi kasir: kelebihan masuk saldo kantin bila flag dinyalakan dan bendahara diberi tahu (§6 no. 10)', function (): void {
    config(['sekolah.payments.overpayment_to_wallet' => true]);
    app(ManualPaymentService::class)->receive(
        $this->treasurer,
        $this->child,
        PaymentMethod::Cash,
        [['invoice_id' => $this->invoice->id, 'amount' => 150_000]],
    );
    fakeMidtransStatus('settlement');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertOk();

    $order = $this->order->fresh();
    expect($order->status)->toBe(PaymentOrderStatus::Paid)
        ->and($order->review_reason)->toBe(PaymentReviewReason::Overpaid)
        ->and(Payment::query()->where('method', PaymentMethod::Midtrans->value)->count())->toBe(0)
        ->and($this->invoice->fresh()->paid_total)->toBe(150_000);

    $entry = WalletEntry::query()->sole();
    expect($entry->type)->toBe(WalletEntryType::Adjustment)
        ->and($entry->amount)->toBe(150_000)
        ->and($entry->idempotency_key)->toBe('midtrans-overpaid:INV-01JWEBHOOKUJI');

    Notification::assertSentTo($this->treasurer, PaymentReviewRequiredNotification::class);
});

test('bawaan (U-05): kelebihan bayar tidak masuk saldo, hanya ditandai tinjau', function (): void {
    $this->invoice->forceFill(['status' => InvoiceStatus::Cancelled])->save();
    fakeMidtransStatus('settlement');

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertOk();

    expect($this->order->fresh()->review_reason)->toBe(PaymentReviewReason::Overpaid)
        ->and(WalletEntry::query()->count())->toBe(0);
    Notification::assertSentTo($this->treasurer, PaymentReviewRequiredNotification::class);
});

test('top-up settlement menambah saldo sekali walau webhook datang dua kali (§6 no. 11)', function (): void {
    $topUp = PaymentOrder::query()->create([
        'order_id' => 'TOP-01JWEBHOOKUJI',
        'purpose' => PaymentOrderPurpose::WalletTopup,
        'student_id' => $this->child->id,
        'guardian_id' => $this->guardian->id,
        'gross_amount' => 50_000,
        'status' => PaymentOrderStatus::Pending,
        'expires_at' => now()->addDay(),
    ]);
    PaymentOrderItem::query()->create([
        'payment_order_id' => $topUp->id,
        'invoice_id' => null,
        'description' => 'Isi saldo kantin',
        'amount' => 50_000,
    ]);
    fakeMidtransStatus('settlement', '50000.00');

    $this->postJson(route('webhooks.midtrans'), webhookBody('TOP-01JWEBHOOKUJI', 'settlement', '50000.00'))->assertOk();
    $this->postJson(route('webhooks.midtrans'), webhookBody('TOP-01JWEBHOOKUJI', 'settlement', '50000.00'))->assertOk();

    $wallet = Wallet::query()->where('student_id', $this->child->id)->sole();
    expect($wallet->balance)->toBe(50_000)
        ->and(WalletEntry::query()->count())->toBe(1)
        ->and(WalletEntry::query()->sole()->idempotency_key)->toBe('midtrans:TOP-01JWEBHOOKUJI')
        ->and($topUp->fresh()->status)->toBe(PaymentOrderStatus::Paid);

    Notification::assertSentTo($this->guardianUser, WalletTopupNotification::class);
});

test('capture dengan challenge tetap pending dan masuk antrean tinjau (§6 no. 14)', function (): void {
    fakeMidtransStatus('capture', '150000.00', ['fraud_status' => 'challenge']);

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI', 'capture'))->assertOk();

    $order = $this->order->fresh();
    expect($order->status)->toBe(PaymentOrderStatus::Pending)
        ->and($order->review_reason)->toBe(PaymentReviewReason::Challenge)
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Unpaid);
});

test('refund pada order lunas tidak diotomatisasi dan ditandai needs_review', function (): void {
    Http::fakeSequence('api.sandbox.midtrans.com/*')
        ->push(midtransStatusBody('settlement'))
        ->push(midtransStatusBody('refund'));

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertOk();
    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI', 'refund'))->assertOk();

    $order = $this->order->fresh();
    expect($order->status)->toBe(PaymentOrderStatus::Paid)
        ->and($order->review_reason)->toBe(PaymentReviewReason::NeedsReview)
        ->and($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

test('Get Status gagal membuat job gagal tanpa menyimpan perubahan agar diulang antrean', function (): void {
    Http::fake(['api.sandbox.midtrans.com/*' => Http::response([], 503)]);

    $notification = PaymentNotification::query()->create([
        'order_id' => 'INV-01JWEBHOOKUJI',
        'transaction_status' => 'settlement',
        'status_code' => '200',
        'signature_valid' => true,
        'payload' => webhookBody('INV-01JWEBHOOKUJI'),
        'received_at' => now(),
    ]);

    expect(fn () => app(MidtransNotificationProcessor::class)->process($notification))
        ->toThrow(MidtransUnavailableException::class);

    expect($notification->fresh()->processed_at)->toBeNull()
        ->and($this->order->fresh()->status)->toBe(PaymentOrderStatus::Pending);
});

test('pelunasan Midtrans menutup bukti transfer wali yang masih menunggu untuk tagihan itu', function (): void {
    fakeMidtransStatus('settlement');

    $proof = TransferProof::query()->create([
        'invoice_id' => $this->invoice->id,
        'student_id' => $this->child->id,
        'guardian_id' => $this->guardian->id,
        'amount' => 150_000,
        'proof_path' => 'transfer-proofs/uji.jpg',
        'status' => TransferProofStatus::Pending,
    ]);

    $this->postJson(route('webhooks.midtrans'), webhookBody('INV-01JWEBHOOKUJI'))->assertOk();

    $proof->refresh();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($proof->status)->toBe(TransferProofStatus::Closed)
        ->and($proof->payment_id)->toBeNull()
        ->and($proof->reviewed_at)->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['action' => 'transfer_proof.closed', 'subject_id' => $proof->id]);
});
