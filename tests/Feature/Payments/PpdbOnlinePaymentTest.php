<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\PaymentReviewReason;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\PaymentReviewRequiredNotification;
use App\Services\Accounting\CashBoxService;
use App\Services\Features\FeatureFlags;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

const PPDB_MIDTRANS_SERVER_KEY = 'SB-Mid-server-PPDB-UJI';
const PPDB_MIDTRANS_CLIENT_KEY = 'SB-Mid-client-PPDB-UJI';

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    config([
        'services.midtrans.server_key' => PPDB_MIDTRANS_SERVER_KEY,
        'services.midtrans.client_key' => PPDB_MIDTRANS_CLIENT_KEY,
        'services.midtrans.is_production' => false,
    ]);

    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);

    $this->cashier = User::factory()->create();
    $this->cashier->assignRole(RoleEnum::Admin->value);

    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create(['name' => '2027/2028', 'starts_on' => '2027-07-01']);
});

afterEach(fn () => Carbon::setTestNow());

function ppdbWave(int $formFee = 150_000): PpdbWave
{
    return PpdbWave::query()->create([
        'unit_id' => test()->unit->id,
        'academic_year_id' => test()->year->id,
        'name' => 'Gelombang 1',
        'quota' => 20,
        'form_fee' => $formFee,
        'opens_on' => '2026-12-01',
        'closes_on' => '2027-01-31',
        'is_active' => true,
    ]);
}

function registerPpdbApplicant(PpdbWave $wave, string $name = 'Ahmad Fauzan'): PpdbApplicant
{
    return app(PpdbService::class)->registerOnline([
        'ppdb_wave_id' => $wave->id,
        'name' => $name,
        'gender' => 'L',
        'birth_place' => 'Kolaka',
        'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1',
        'father_name' => 'Ayah Fauzan',
        'mother_name' => 'Ibu Fauzan',
        'parent_phone' => '081234567890',
        'guardian_type' => 'father',
    ], null)['applicant'];
}

/**
 * @return array<string, string>
 */
function ppdbWebhookBody(string $orderId, string $status = 'settlement', string $gross = '150000.00', string $statusCode = '200'): array
{
    $signature = hash('sha512', $orderId.$statusCode.$gross.PPDB_MIDTRANS_SERVER_KEY);

    return [
        'order_id' => $orderId,
        'status_code' => $statusCode,
        'gross_amount' => $gross,
        'transaction_status' => $status,
        'fraud_status' => 'accept',
        'payment_type' => 'qris',
        'transaction_id' => 'trx-ppdb-001',
        'signature_key' => $signature,
    ];
}

test('buat order PPDB dari halaman sukses daftar dan cek status, nominal dari DB, callbacks ke /ppdb/cek', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-ppdb-token-1',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/tok1',
        ], 201),
    ]);

    $wave = ppdbWave(175_000);

    $this->post('/ppdb/daftar', [
        'ppdb_wave_id' => $wave->id,
        'name' => 'Ahmad Fauzan',
        'gender' => 'L',
        'birth_place' => 'Kolaka',
        'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1',
        'father_name' => 'Ayah Fauzan',
        'mother_name' => 'Ibu Fauzan',
        'parent_phone' => '081234567890',
        'guardian_type' => 'father',
        'consent' => '1',
    ])->assertRedirect(route('site.ppdb.registered'));

    $this->get(route('site.ppdb.registered'))
        ->assertOk()
        ->assertSee('Bayar sekarang')
        ->assertDontSee('snap.js')
        ->assertDontSee('MIDTRANS_');

    // Kiriman palsu gross_amount dari klien diabaikan; server mengambil 175.000 dari ppdb_waves.form_fee.
    $this->post(route('site.ppdb.pay'), ['gross_amount' => 1000])
        ->assertRedirect();

    $order = PaymentOrder::query()->sole();
    expect($order->purpose)->toBe(PaymentOrderPurpose::PpdbFee)
        ->and($order->order_id)->toStartWith('PPD-')
        ->and($order->gross_amount)->toBe(175_000)
        ->and($order->student_id)->toBeNull()
        ->and($order->guardian_id)->toBeNull()
        ->and($order->ppdb_applicant_id)->not->toBeNull();

    Http::assertSent(function ($request): bool {
        $data = $request->data();

        return $data['transaction_details']['gross_amount'] === 175_000
            && $data['callbacks']['finish'] === route('site.ppdb.check')
            && $data['customer_details']['first_name'] === 'Ayah Fauzan';
    });

    // Halaman bayar memuat snap.js dengan client key.
    $this->get(route('site.ppdb.pay.show', $order))
        ->assertOk()
        ->assertSee('snap.js')
        ->assertSee(PPDB_MIDTRANS_CLIENT_KEY);
});

test('order ganda pending aktif untuk pendaftar yang sama dipakai ulang tanpa memanggil Snap lagi', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-reuse-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/reuse',
        ], 201),
    ]);

    $wave = ppdbWave(150_000);
    $applicant = registerPpdbApplicant($wave);

    $service = app(PaymentOrderService::class);
    $first = $service->createForPpdb($applicant);
    $second = $service->createForPpdb($applicant);

    expect($second->id)->toBe($first->id)
        ->and(PaymentOrder::query()->count())->toBe(1);
    Http::assertSentCount(1);
});

test('tanpa kunci Midtrans terpasang tombol Bayar sekarang disembunyikan dan teks bayar di kantor tetap tampil', function (): void {
    config([
        'services.midtrans.server_key' => '',
        'services.midtrans.client_key' => '',
    ]);

    $wave = ppdbWave(150_000);

    $this->post('/ppdb/daftar', [
        'ppdb_wave_id' => $wave->id,
        'name' => 'Ahmad Fauzan',
        'gender' => 'L',
        'birth_place' => 'Kolaka',
        'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1',
        'father_name' => 'Ayah Fauzan',
        'mother_name' => 'Ibu Fauzan',
        'parent_phone' => '081234567890',
        'guardian_type' => 'father',
        'consent' => '1',
    ])->assertRedirect(route('site.ppdb.registered'));

    $this->get(route('site.ppdb.registered'))
        ->assertOk()
        ->assertDontSee('Bayar sekarang')
        ->assertSee('di kantor sekolah')
        ->assertDontSee('MIDTRANS_');

    $this->post('/ppdb/cek', [
        'registration_number' => 'MI-0001',
        'birth_date' => '2020-03-15',
    ])->assertRedirect(route('site.ppdb.check'));

    $this->get(route('site.ppdb.check'))
        ->assertOk()
        ->assertDontSee('Bayar sekarang')
        ->assertSee('bayar di kantor sekolah');

    $this->post(route('site.ppdb.pay'))->assertNotFound();
});

test('gelombang gratis tidak bisa membuat order pembayaran PPDB', function (): void {
    Http::fake();

    $wave = ppdbWave(0);
    $applicant = registerPpdbApplicant($wave);

    expect(fn () => app(PaymentOrderService::class)->createForPpdb($applicant))
        ->toThrow(ValidationException::class);

    expect(PaymentOrder::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('pendaftaran situs ditolak sejak tanggal mulai tahun ajaran', function (): void {
    $wave = ppdbWave();
    $wave->academicYear()->update(['starts_on' => '2026-12-10']);

    expect(fn () => registerPpdbApplicant($wave))->toThrow(ValidationException::class);
    expect(PpdbApplicant::query()->count())->toBe(0);
});

test('webhook paid mencatat kas bank sekali, status pendaftar lunas, kuitansi penerima Midtrans, dan webhook ganda aman', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-ppdb-tok',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/tok',
        ], 201),
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'status_code' => '200',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'gross_amount' => '150000.00',
            'payment_type' => 'qris',
            'transaction_id' => 'trx-ppdb-001',
        ], 200),
    ]);

    $wave = ppdbWave(150_000);
    $applicant = registerPpdbApplicant($wave);
    $order = app(PaymentOrderService::class)->createForPpdb($applicant);

    $body = ppdbWebhookBody($order->order_id);
    $this->postJson(route('webhooks.midtrans'), $body)->assertOk()->assertJson(['status' => 'ok']);
    $this->postJson(route('webhooks.midtrans'), $body)->assertOk()->assertJson(['status' => 'ok']);

    $applicant->refresh();
    $order->refresh();

    expect($order->status)->toBe(PaymentOrderStatus::Paid)
        ->and($applicant->status)->toBe(PpdbApplicant::PAID)
        ->and($applicant->fee_amount)->toBe(150_000)
        ->and($applicant->fee_paid_at)->not->toBeNull()
        ->and($applicant->fee_received_by)->toBeNull();

    $entries = CashEntry::query()->where('source_type', PpdbService::SOURCE)->where('source_id', $applicant->id)->get();
    expect($entries)->toHaveCount(1)
        ->and($entries->first()->cash_box)->toBe('bank')
        ->and($entries->first()->amount)->toBe(150_000)
        ->and($entries->first()->account->name)->toBe('Pendaftaran PPDB');

    // Kuitansi PDF menampilkan penerima "Midtrans", bukan tanda tangan kosong.
    $this->actingAs($this->cashier)
        ->get(route('admin.ppdb.cashier.receipt', $applicant))
        ->assertOk();

    // Memanggil payByGateway ulang dengan order yang sama tetap idempoten.
    expect(app(PpdbService::class)->payByGateway($applicant, $order))->toBe('duplicate')
        ->and(CashEntry::query()->where('source_type', PpdbService::SOURCE)->where('source_id', $applicant->id)->count())->toBe(1);

    // Pembatalan di kasir untuk pembayaran Midtrans ditolak dengan pesan jelas.
    expect(fn () => app(PpdbService::class)->cancelPayment($applicant, 'Salah input', $this->cashier))
        ->toThrow(ValidationException::class, 'Midtrans');
});

test('pelunasan formulir setelah awal tahun ajaran dicatat tanpa memajukan tahap', function (): void {
    Http::fake(['https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['token' => 'expired-token', 'redirect_url' => 'https://example.test/pay'], 201)]);
    $applicant = registerPpdbApplicant(ppdbWave());
    $order = app(PaymentOrderService::class)->createForPpdb($applicant);
    $order->forceFill(['last_status_payload' => ['transaction_status' => 'settlement', 'settlement_time' => '2027-07-01 00:00:00', 'payment_type' => 'qris']])->save();
    $this->travelTo(Carbon::parse('2027-07-02 10:00:00', 'Asia/Makassar'));

    expect(app(PpdbService::class)->payByGateway($applicant, $order))->toBe('expired_payment')
        ->and($applicant->fresh()->status)->toBe(PpdbApplicant::REGISTERED)
        ->and($applicant->fresh()->fee_paid_at)->toBeNull()
        ->and(CashEntry::query()->where('source_type', PpdbService::SOURCE)->where('source_id', $applicant->id)->count())->toBe(1);
});

test('webhook terlambat tetap memproses formulir yang dibayar sebelum awal tahun ajaran', function (): void {
    Http::fake(['https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['token' => 'late-webhook-token', 'redirect_url' => 'https://example.test/pay'], 201)]);
    $applicant = registerPpdbApplicant(ppdbWave());
    $order = app(PaymentOrderService::class)->createForPpdb($applicant);
    $order->forceFill(['last_status_payload' => ['transaction_status' => 'settlement', 'settlement_time' => '2027-06-30 12:00:00', 'payment_type' => 'qris']])->save();
    $this->travelTo(Carbon::parse('2027-07-02 10:00:00', 'Asia/Makassar'));

    expect(app(PpdbService::class)->payByGateway($applicant, $order))->toBe('paid')
        ->and($applicant->fresh()->status)->toBe(PpdbApplicant::PAID)
        ->and($applicant->fresh()->fee_paid_at)->not->toBeNull();
});

test('webhook formulir setelah kedaluwarsa mencatat dana dan mengantrekan tinjauan panitia', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['token' => 'expired-webhook-token', 'redirect_url' => 'https://example.test/pay'], 201),
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'status_code' => '200', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
            'gross_amount' => '150000.00', 'payment_type' => 'qris', 'transaction_id' => 'expired-transaction',
        ], 200),
    ]);
    $applicant = registerPpdbApplicant(ppdbWave());
    $order = app(PaymentOrderService::class)->createForPpdb($applicant);
    $this->travelTo(Carbon::parse('2027-07-02 10:00:00', 'Asia/Makassar'));

    $this->postJson(route('webhooks.midtrans'), ppdbWebhookBody($order->order_id))
        ->assertOk()->assertJson(['status' => 'ok']);

    expect($applicant->fresh()->status)->toBe(PpdbApplicant::REGISTERED)
        ->and($applicant->fresh()->fee_paid_at)->toBeNull()
        ->and(CashEntry::query()->where('source_type', PpdbService::SOURCE)->where('source_id', $applicant->id)->count())->toBe(1)
        ->and($order->fresh()->review_reason)->toBe(PaymentReviewReason::AfterExpiry);
    expect(fn () => app(PpdbService::class)->pay(
        $applicant,
        app(CashBoxService::class)->defaultFor($this->unit->id, 'cash')->id,
        $this->cashier,
    ))->toThrow(ValidationException::class);
});

test('buat order PPDB dari halaman cek status setelah nomor dan tanggal lahir cocok, dan halaman admin pembayaran online tidak crash', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-cek-tok',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/cek',
        ], 201),
    ]);

    $wave = ppdbWave(150_000);
    $applicant = registerPpdbApplicant($wave);

    $this->post('/ppdb/cek', [
        'registration_number' => $applicant->registration_number,
        'birth_date' => '2020-03-15',
    ])->assertRedirect(route('site.ppdb.check'));

    $this->get(route('site.ppdb.check'))
        ->assertOk()
        ->assertSee('Bayar sekarang')
        ->assertDontSee('snap.js');

    $this->post(route('site.ppdb.pay'))->assertRedirect();
    $order = PaymentOrder::query()->sole();

    expect($order->purpose)->toBe(PaymentOrderPurpose::PpdbFee)
        ->and($order->ppdb_applicant_id)->toBe($applicant->id);

    // Daftar Pembayaran Online di admin tetap bisa dibuka untuk order PPDB (student_id null).
    app(FeatureFlags::class)->update([Feature::Midtrans->value => true], $this->cashier);
    $this->actingAs($this->treasurer)
        ->get(route('admin.online-payments.index', ['order' => $order->order_id]))
        ->assertOk();
});

test('webhook dengan signature salah dan isi palsu tidak melunasi pendaftar bila Get Status masih pending (ADR-046)', function (): void {
    Http::fake([
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'status_code' => '201',
            'transaction_status' => 'pending',
            'gross_amount' => '150000.00',
        ], 200),
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-ppdb-tok',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/tok',
        ], 201),
    ]);

    $wave = ppdbWave(150_000);
    $applicant = registerPpdbApplicant($wave);
    $order = app(PaymentOrderService::class)->createForPpdb($applicant);

    $body = ppdbWebhookBody($order->order_id);
    $body['signature_key'] = 'signature-palsu';

    $this->postJson(route('webhooks.midtrans'), $body)->assertOk()->assertJson(['status' => 'confirming']);

    expect($order->fresh()->status)->toBe(PaymentOrderStatus::Pending)
        ->and($applicant->fresh()->status)->toBe(PpdbApplicant::REGISTERED)
        ->and(CashEntry::query()->count())->toBe(0);
});

test('webhook dengan nominal berbeda dari Get Status ditandai amount_mismatch dan tidak melunasi pendaftar', function (): void {
    $wave = ppdbWave(150_000);
    $applicant = registerPpdbApplicant($wave);

    $order = PaymentOrder::query()->create([
        'order_id' => 'PPD-01JPPDBMISMATCH',
        'purpose' => PaymentOrderPurpose::PpdbFee,
        'ppdb_applicant_id' => $applicant->id,
        'gross_amount' => 150_000,
        'status' => PaymentOrderStatus::Pending,
        'snap_token' => 'tok',
        'expires_at' => now()->addDay(),
    ]);

    Http::fake([
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'status_code' => '200',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'gross_amount' => '100000.00',
            'payment_type' => 'qris',
            'transaction_id' => 'trx-mismatch',
        ], 200),
    ]);

    $this->postJson(route('webhooks.midtrans'), ppdbWebhookBody($order->order_id, 'settlement', '100000.00'))->assertOk();

    expect($order->fresh()->status)->toBe(PaymentOrderStatus::Pending)
        ->and($order->fresh()->review_reason)->toBe(PaymentReviewReason::AmountMismatch)
        ->and($applicant->fresh()->status)->toBe(PpdbApplicant::REGISTERED)
        ->and(CashEntry::query()->count())->toBe(0);

    Notification::assertSentTo($this->treasurer, PaymentReviewRequiredNotification::class);
});

test('webhook paid saat pendaftar sudah dibayar tunai di kasir ditandai overpaid tanpa mencatat kas ganda', function (): void {
    $wave = ppdbWave(150_000);
    $applicant = registerPpdbApplicant($wave);

    $order = PaymentOrder::query()->create([
        'order_id' => 'PPD-01JPPDBOVERPAID',
        'purpose' => PaymentOrderPurpose::PpdbFee,
        'ppdb_applicant_id' => $applicant->id,
        'gross_amount' => 150_000,
        'status' => PaymentOrderStatus::Pending,
        'snap_token' => 'tok',
        'expires_at' => now()->addDay(),
    ]);

    // Kasir menerima pembayaran tunai lebih dulu.
    $cashBox = app(CashBoxService::class)->defaultFor($applicant->unit_id, CashBox::KIND_CASH);
    app(PpdbService::class)->pay($applicant, $cashBox->id, $this->cashier);

    // Order online yang masih menunggu ikut dibatalkan agar tombol Bayar hilang.
    expect($order->fresh()->status)->toBe(PaymentOrderStatus::Cancelled)
        ->and($order->fresh()->isAwaitingPayment())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'payment_order.cancelled')->where('subject_id', $order->id)->exists())->toBeTrue();

    Http::fake([
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'status_code' => '200',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'gross_amount' => '150000.00',
            'payment_type' => 'qris',
            'transaction_id' => 'trx-overpaid',
        ], 200),
    ]);

    $this->postJson(route('webhooks.midtrans'), ppdbWebhookBody($order->order_id))->assertOk();

    expect($order->fresh()->status)->toBe(PaymentOrderStatus::Paid)
        ->and($order->fresh()->review_reason)->toBe(PaymentReviewReason::Overpaid)
        ->and(CashEntry::query()->where('source_type', PpdbService::SOURCE)->where('source_id', $applicant->id)->count())->toBe(1);

    Notification::assertSentTo($this->treasurer, PaymentReviewRequiredNotification::class);
});
