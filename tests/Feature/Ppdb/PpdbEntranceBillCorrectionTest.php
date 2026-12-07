<?php

declare(strict_types=1);

use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\PaymentReviewReason;
use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\CashBox;
use App\Models\FeeType;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Payments\MidtransNotificationProcessor;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use App\Services\Ppdb\PpdbReregistrationPolicy;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00', 'Asia/Makassar'));
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);

    $this->spp = FeeType::factory()->create([
        'unit_id' => $this->unit->id,
        'category' => FeeType::CATEGORY_SPP,
        'default_amount' => 500000,
        'is_active' => true,
    ]);

    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2027-07-01'])->id,
        'name' => 'Gelombang 1',
        'quota' => 2,
        'form_fee' => 100000,
        'flow' => PpdbFlow::Staged,
        'is_active' => true,
    ]);

    app(PpdbEntranceBillService::class)->configureComponents(
        $this->wave,
        [
            'L' => [['name' => 'Uang pembangunan', 'amount' => 1000000]],
            'P' => [['name' => 'Uang pembangunan', 'amount' => 900000]],
        ],
        $this->admin,
        $this->spp->id,
        500000,
    );

    $this->makePassedApplicant = function (string $number, array $attributes = []): PpdbApplicant {
        $user = User::factory()->create();
        $user->assignRole(Role::Student->value);

        $applicant = new PpdbApplicant;
        $applicant->forceFill([
            'unit_id' => $this->unit->id,
            'ppdb_wave_id' => $this->wave->id,
            'registration_number' => $number,
            'name' => 'Pendaftar '.$number,
            'gender' => 'L',
            'status' => PpdbApplicant::PAID,
            'fee_paid_at' => now(),
            'decision' => 'passed',
            'result_announced_at' => now(),
            'user_id' => $user->id,
            ...$attributes,
        ])->save();

        return $applicant->fresh();
    };
});

test('voidBill membatalkan tagihan belum lunas, membatalkan order pending, mencatat audit, dan dikecualikan dari tagihan aktif', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-1', 'redirect_url' => 'https://snap.test/1'], 201),
    ]);

    $applicant = ($this->makePassedApplicant)('MI-0001');
    $billService = app(PpdbEntranceBillService::class);
    $bill = $billService->issueForApplicant($this->wave->fresh(), $applicant, $this->admin);
    expect($bill)->not->toBeNull();

    $order = app(PaymentOrderService::class)->createForPpdbEntrance($bill, $applicant->user);
    expect($order->status)->toBe(PaymentOrderStatus::Pending);

    $voided = $billService->voidBill($bill, 'Salah nominal SPP awal', $this->admin);

    expect($voided->voided_at)->not->toBeNull()
        ->and($voided->voided_by)->toBe($this->admin->id)
        ->and($voided->void_reason)->toBe('Salah nominal SPP awal')
        ->and($voided->isVoided())->toBeTrue()
        ->and($order->fresh()->status)->toBe(PaymentOrderStatus::Cancelled)
        ->and(PpdbEntranceBill::query()->whereKey($bill->id)->exists())->toBeTrue()
        ->and($applicant->fresh()->entranceBill)->toBeNull()
        ->and(PpdbApplicant::query()->whereKey($applicant->id)->whereDoesntHave('entranceBill')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'ppdb.entrance_bill_voided')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'payment_order.cancelled')->count())->toBe(1);
});

test('voidBill mewajibkan alasan, menolak tagihan lunas, order paid, pendaftar converted, dan lintas unit', function (): void {
    $applicant = ($this->makePassedApplicant)('MI-0002');
    $billService = app(PpdbEntranceBillService::class);
    $bill = $billService->issueForApplicant($this->wave->fresh(), $applicant, $this->admin);
    expect($bill)->not->toBeNull();

    // Alasan kosong ditolak
    expect(fn () => $billService->voidBill($bill, '   ', $this->admin))
        ->toThrow(ValidationException::class);

    // Lintas unit (UnitScope) ditolak
    $otherUnit = Unit::factory()->create(['code' => 'RA']);
    $otherOperator = User::factory()->create();
    $otherOperator->assignRole(Role::Teacher->value);
    $otherOperator->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $otherOperator->id, 'unit_id' => $otherUnit->id]);
    expect(fn () => $billService->voidBill($bill, 'Alasan sah', $otherOperator))
        ->toThrow(AuthorizationException::class);

    // Order berstatus paid menolak pembatalan
    $paidOrder = PaymentOrder::query()->create([
        'order_id' => 'PPE-01TESTPAIDORDER0000000001',
        'ppdb_applicant_id' => $applicant->id,
        'ppdb_entrance_bill_id' => $bill->id,
        'purpose' => PaymentOrderPurpose::PpdbEntranceFee,
        'gross_amount' => $bill->amount,
        'status' => PaymentOrderStatus::Paid,
        'expires_at' => now()->addDay(),
        'paid_at' => now(),
    ]);
    expect(fn () => $billService->voidBill($bill, 'Alasan sah', $this->admin))
        ->toThrow(ValidationException::class);
    $paidOrder->forceFill(['status' => PaymentOrderStatus::Expired])->save();

    // Tagihan lunas menolak pembatalan
    $box = app(CashBoxService::class)->defaultFor($this->unit->id, CashBox::KIND_CASH);
    app(PpdbEntrancePaymentService::class)->payCash($bill, $box->id, $this->admin);
    expect(fn () => $billService->voidBill($bill->fresh(), 'Alasan sah', $this->admin))
        ->toThrow(ValidationException::class);

    // Pendaftar CONVERTED menolak pembatalan
    $converted = ($this->makePassedApplicant)('MI-0003', ['status' => PpdbApplicant::CONVERTED]);
    $convertedBill = $billService->issueForApplicant($this->wave->fresh(), $converted, $this->admin);
    expect(fn () => $billService->voidBill($convertedBill, 'Alasan sah', $this->admin))
        ->toThrow(ValidationException::class);
});

test('reissueBill membatalkan tagihan lama, menerbitkan tagihan baru dengan tarif terbaru dan tenggat lama, serta idempoten', function (): void {
    $applicant = ($this->makePassedApplicant)('MI-0004');
    $billService = app(PpdbEntranceBillService::class);
    $oldBill = $billService->issueForApplicant($this->wave->fresh(), $applicant, $this->admin);
    expect($oldBill)->not->toBeNull()
        ->and($oldBill->amount)->toBe(1500000);

    $oldDueAt = $oldBill->due_at;

    // Panitia mengubah pengaturan gelombang (SPP turun jadi 250.000)
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Makassar'));
    $billService->configureComponents(
        $this->wave->fresh(),
        [
            'L' => [['name' => 'Uang pembangunan', 'amount' => 1000000]],
            'P' => [['name' => 'Uang pembangunan', 'amount' => 900000]],
        ],
        $this->admin,
        $this->spp->id,
        250000,
    );

    $preview = $billService->previewReissue($oldBill->fresh(), $this->admin);
    expect($preview['current_amount'])->toBe(1500000)
        ->and($preview['new_amount'])->toBe(1250000)
        ->and($preview['difference'])->toBe(-250000);

    $newBill = $billService->reissueBill($oldBill->fresh(), 'Sesuaikan SPP gelombang menjadi 250 ribu', $this->admin);

    expect($newBill->id)->not->toBe($oldBill->id)
        ->and($oldBill->fresh()->isVoided())->toBeTrue()
        ->and($newBill->isVoided())->toBeFalse()
        ->and($newBill->amount)->toBe(1250000)
        ->and($newBill->spp_amount)->toBe(250000)
        ->and($newBill->due_at->equalTo($oldDueAt))->toBeTrue()
        ->and(PpdbEntranceBill::query()->where('ppdb_applicant_id', $applicant->id)->active()->count())->toBe(1)
        ->and(PpdbEntranceBill::query()->where('ppdb_applicant_id', $applicant->id)->count())->toBe(2);

    // Idempoten: pemanggilan ulang dengan ID tagihan lama mengembalikan tagihan aktif yang sama tanpa duplikat
    $again = $billService->reissueBill($oldBill->fresh(), 'Ulangi', $this->admin);
    expect($again->id)->toBe($newBill->id)
        ->and(PpdbEntranceBill::query()->where('ppdb_applicant_id', $applicant->id)->active()->count())->toBe(1);
});

test('reissueBill menjaga tagihan lama tetap utuh jika gagal di tengah transaksi', function (): void {
    $applicant = ($this->makePassedApplicant)('MI-0005');
    $billService = app(PpdbEntranceBillService::class);
    $bill = $billService->issueForApplicant($this->wave->fresh(), $applicant, $this->admin);
    expect($bill)->not->toBeNull();

    // Paksa entrance_fee gelombang menjadi null agar penerbitan ulang gagal
    $this->wave->forceFill(['entrance_fee' => null])->save();

    expect(fn () => $billService->reissueBill($bill, 'Coba terbit ulang', $this->admin))
        ->toThrow(ValidationException::class);

    expect($bill->fresh()->isVoided())->toBeFalse()
        ->and($applicant->fresh()->entranceBill?->id)->toBe($bill->id);
});

test('webhook Midtrans untuk order uang pangkal yang sudah dibatalkan menandai overpaid untuk ditinjau tanpa melunasi tagihan batal', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-2', 'redirect_url' => 'https://snap.test/2'], 201),
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'order_id' => 'PPE-TEST',
            'status_code' => '200',
            'transaction_status' => 'settlement',
            'gross_amount' => '1500000.00',
            'payment_type' => 'qris',
            'transaction_id' => 'trx-voided-1',
        ], 200),
    ]);

    $applicant = ($this->makePassedApplicant)('MI-0006');
    $billService = app(PpdbEntranceBillService::class);
    $bill = $billService->issueForApplicant($this->wave->fresh(), $applicant, $this->admin);
    $order = app(PaymentOrderService::class)->createForPpdbEntrance($bill, $applicant->user);

    $billService->voidBill($bill, 'Tagihan dibatalkan panitia', $this->admin);
    expect($order->fresh()->status)->toBe(PaymentOrderStatus::Cancelled);

    $processor = app(MidtransNotificationProcessor::class);
    $result = DB::transaction(function () use ($processor, $order): string {
        $locked = $processor->lockOrderForReconcile($order->id);

        return $processor->reconcile($locked);
    });

    expect($result)->toBe('paid_overpaid')
        ->and($order->fresh()->status)->toBe(PaymentOrderStatus::Paid)
        ->and($order->fresh()->review_reason)->toBe(PaymentReviewReason::Overpaid)
        ->and($bill->fresh()->paid_at)->toBeNull()
        ->and($bill->fresh()->isVoided())->toBeTrue();
});

test('kebijakan kuota daftar ulang tidak menghitung tagihan yang sudah dibatalkan', function (): void {
    $this->wave->forceFill(['quota' => 2, 'reregistration_final_on' => '2027-02-01'])->save();

    $first = ($this->makePassedApplicant)('MI-0007');
    $billService = app(PpdbEntranceBillService::class);
    $firstBill = $billService->issueForApplicant($this->wave->fresh(), $first, $this->admin);
    $billService->voidBill($firstBill, 'Batal', $this->admin);

    $second = ($this->makePassedApplicant)('MI-0008');
    $secondBill = $billService->issueForApplicant($this->wave->fresh(), $second, $this->admin);

    $reason = app(PpdbReregistrationPolicy::class)->rejectionReason(
        $this->wave->fresh(),
        $secondBill,
        $secondBill->due_at->addDay(),
    );

    expect($reason)->toBeNull();
});

test('voidBill menolak tagihan tanpa paid_at yang memiliki entri kas aktif dan mengizinkan setelah entri kas dibalik', function (): void {
    $applicant = ($this->makePassedApplicant)('MI-0009');
    $billService = app(PpdbEntranceBillService::class);
    $bill = $billService->issueForApplicant($this->wave->fresh(), $applicant, $this->admin);
    expect($bill)->not->toBeNull();

    $box = app(CashBoxService::class)->defaultFor($this->unit->id, CashBox::KIND_CASH);
    $ledger = app(CashLedgerService::class);
    $entry = $ledger->record([
        'unit_id' => $this->unit->id,
        'entry_date' => now()->toDateString(),
        'cash_box_id' => $box->id,
        'cash_account_id' => $ledger->systemAccount($this->unit->id, PpdbEntrancePaymentService::SOURCE, 'Uang Pangkal PPDB', 'in')->id,
        'amount' => $bill->entranceAmount(),
        'reference_no' => 'PANGKAL-'.$bill->id,
        'counterparty' => $applicant->name,
        'description' => 'Entri kas aktif uji',
        'source_type' => PpdbEntrancePaymentService::SOURCE,
        'source_id' => $bill->id,
    ], $this->admin);

    expect($bill->fresh()->paid_at)->toBeNull()
        ->and(fn () => $billService->voidBill($bill->fresh(), 'Coba batal saat ada kas aktif', $this->admin))
        ->toThrow(ValidationException::class);

    $ledger->reverse($entry, 'Koreksi entri kas uji', $this->admin, allowNegative: true);

    $voided = $billService->voidBill($bill->fresh(), 'Batal setelah kas dibalik', $this->admin);
    expect($voided->isVoided())->toBeTrue();
});

test('kendala unik DB menolak dua tagihan aktif untuk pendaftar yang sama namun mengizinkan tagihan batal dan tagihan aktif baru', function (): void {
    $applicant = ($this->makePassedApplicant)('MI-0010');
    $billService = app(PpdbEntranceBillService::class);
    $first = $billService->issueForApplicant($this->wave->fresh(), $applicant, $this->admin);
    expect($first)->not->toBeNull();

    expect(fn () => PpdbEntranceBill::query()->create([
        'ppdb_applicant_id' => $applicant->id,
        'amount' => 1500000,
        'entrance_amount' => 1000000,
        'spp_amount' => 500000,
        'issued_at' => now(),
        'due_at' => now()->addMonth(),
    ]))->toThrow(QueryException::class);

    $billService->voidBill($first, 'Batalkan tagihan pertama', $this->admin);

    $second = PpdbEntranceBill::query()->create([
        'ppdb_applicant_id' => $applicant->id,
        'amount' => 1500000,
        'entrance_amount' => 1000000,
        'spp_amount' => 500000,
        'issued_at' => now(),
        'due_at' => now()->addMonth(),
    ]);

    expect($second->id)->not->toBe($first->id)
        ->and($applicant->fresh()->entranceBill?->id)->toBe($second->id);
});
