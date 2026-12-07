<?php

declare(strict_types=1);

use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\CashBox;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use App\Services\Ppdb\PpdbService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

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
        'quota' => 1,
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

    $this->makeApplicant = function (string $number, array $attributes = []): PpdbApplicant {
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
            'decision' => 'pending',
            'user_id' => $user->id,
            ...$attributes,
        ])->save();

        return $applicant->fresh();
    };
});

test('resetDecision ditolak bila ada tagihan aktif, order uang pangkal pending atau paid, atau pembayaran uang pangkal', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-1', 'redirect_url' => 'https://snap.test/1'], 201),
    ]);

    $ppdb = app(PpdbService::class);
    $billService = app(PpdbEntranceBillService::class);

    $applicant = ($this->makeApplicant)('MI-0001');
    $ppdb->score($applicant, 85, 85, 'passed', 'Lulus awal', $this->admin);
    $bill = $applicant->fresh()->entranceBill;
    expect($bill)->not->toBeNull();

    // 1. Ditolak karena masih punya tagihan aktif
    expect(fn () => $ppdb->resetDecision($applicant->fresh(), 'Koreksi kelulusan', $this->admin))
        ->toThrow(ValidationException::class);

    // 2. Ditolak jika punya order pending meski tagihan belum ada/sudah dibatalkan (simulasi order pending terpisah)
    $order = app(PaymentOrderService::class)->createForPpdbEntrance($bill, $applicant->user);
    expect($order->status)->toBe(PaymentOrderStatus::Pending);

    // Void tagihan otomatis membatalkan order pending; buat order pending baru yang menggantung untuk uji penjagaan order pending
    $billService->voidBill($bill, 'Batalkan tagihan', $this->admin);
    $danglingPending = PaymentOrder::query()->create([
        'order_id' => 'PPE-01TESTPENDINGORDER0000001',
        'ppdb_applicant_id' => $applicant->id,
        'ppdb_entrance_bill_id' => $bill->id,
        'purpose' => PaymentOrderPurpose::PpdbEntranceFee,
        'gross_amount' => 1500000,
        'status' => PaymentOrderStatus::Pending,
        'expires_at' => now()->addDay(),
    ]);
    expect(fn () => $ppdb->resetDecision($applicant->fresh(), 'Koreksi kelulusan', $this->admin))
        ->toThrow(ValidationException::class);

    // 3. Ditolak jika ada order berstatus paid
    $danglingPending->forceFill(['status' => PaymentOrderStatus::Paid, 'paid_at' => now()])->save();
    expect(fn () => $ppdb->resetDecision($applicant->fresh(), 'Koreksi kelulusan', $this->admin))
        ->toThrow(ValidationException::class);
    $danglingPending->forceFill(['status' => PaymentOrderStatus::Cancelled, 'paid_at' => null])->save();

    // 4. Ditolak jika ada entri kas aktif uang pangkal pada tagihan pendaftar
    $box = app(CashBoxService::class)->defaultFor($this->unit->id, CashBox::KIND_CASH);
    $ledger = app(CashLedgerService::class);
    $ledger->record([
        'unit_id' => $this->unit->id,
        'entry_date' => now()->toDateString(),
        'cash_box_id' => $box->id,
        'cash_account_id' => $ledger->systemAccount($this->unit->id, PpdbEntrancePaymentService::SOURCE, 'Uang Pangkal PPDB', 'in')->id,
        'amount' => 1000000,
        'reference_no' => 'PANGKAL-'.$bill->id,
        'counterparty' => $applicant->name,
        'description' => 'Entri kas aktif uji reset',
        'source_type' => PpdbEntrancePaymentService::SOURCE,
        'source_id' => $bill->id,
    ], $this->admin);
    expect(fn () => $ppdb->resetDecision($applicant->fresh(), 'Koreksi kelulusan', $this->admin))
        ->toThrow(ValidationException::class);
});

test('resetDecision diizinkan setelah voidBill, mengosongkan decision dan result_announced_at, mencatat audit tanpa notifikasi', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-2', 'redirect_url' => 'https://snap.test/2'], 201),
    ]);

    $ppdb = app(PpdbService::class);
    $billService = app(PpdbEntranceBillService::class);

    $applicant = ($this->makeApplicant)('MI-0002');
    $ppdb->score($applicant, 88, 90, 'passed', 'Lulus tahap 1', $this->admin);
    $bill = $applicant->fresh()->entranceBill;
    app(PaymentOrderService::class)->createForPpdbEntrance($bill, $applicant->user);

    // score() tetap menolak kembali ke pending setelah diumumkan (ADR-060)
    expect(fn () => $ppdb->score($applicant->fresh(), 88, 90, 'pending', 'Coba via score', $this->admin))
        ->toThrow(ValidationException::class);

    Notification::fake();
    $billService->voidBill($bill, 'Salah menilai pendaftar', $this->admin);

    $reset = $ppdb->resetDecision($applicant->fresh(), 'Kembalikan ke belum dinilai karena salah klik', $this->admin);

    expect($reset->decision)->toBe('pending')
        ->and($reset->result_announced_at)->toBeNull()
        ->and($reset->decision_note)->toBeNull()
        ->and($reset->isResultAnnounced())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'ppdb.decision_reset')->count())->toBe(1);
    Notification::assertNothingSent();

    // Idempoten bila dipanggil ulang
    $again = $ppdb->resetDecision($reset->fresh(), 'Ulangi', $this->admin);
    expect($again->decision)->toBe('pending')
        ->and(AuditLog::query()->where('action', 'ppdb.decision_reset')->count())->toBe(1);
});

test('resetDecision mewajibkan alasan dan menolak lintas unit, pendaftar converted, serta pendaftar gugur', function (): void {
    $ppdb = app(PpdbService::class);

    // Pendaftar tidak lulus (belum ada tagihan)
    $failed = ($this->makeApplicant)('MI-0003');
    $ppdb->score($failed, 40, 40, 'failed', 'Belum memenuhi', $this->admin);

    // Alasan kosong ditolak
    expect(fn () => $ppdb->resetDecision($failed->fresh(), '   ', $this->admin))
        ->toThrow(ValidationException::class);

    // Alasan > 1000 karakter ditolak
    expect(fn () => $ppdb->resetDecision($failed->fresh(), str_repeat('a', 1001), $this->admin))
        ->toThrow(ValidationException::class);

    // Lintas unit (UnitScope) ditolak
    $otherUnit = Unit::factory()->create(['code' => 'RA']);
    $otherStaff = User::factory()->create();
    $otherStaff->assignRole(Role::Teacher->value);
    $otherStaff->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $otherStaff->id, 'unit_id' => $otherUnit->id]);
    expect(fn () => $ppdb->resetDecision($failed->fresh(), 'Alasan sah', $otherStaff))
        ->toThrow(AuthorizationException::class);

    // Tanpa izin ditolak
    $noPerm = User::factory()->create();
    $noPerm->assignRole(Role::Teacher->value);
    expect(fn () => $ppdb->resetDecision($failed->fresh(), 'Alasan sah', $noPerm))
        ->toThrow(AuthorizationException::class);

    // Pendaftar CONVERTED ditolak
    $converted = ($this->makeApplicant)('MI-0004', ['status' => PpdbApplicant::CONVERTED, 'decision' => 'passed', 'result_announced_at' => now()]);
    expect(fn () => $ppdb->resetDecision($converted, 'Alasan sah', $this->admin))
        ->toThrow(ValidationException::class);

    // Pendaftar gugur ditolak
    $disqualified = ($this->makeApplicant)('MI-0005', ['decision' => 'passed', 'result_announced_at' => now(), 'disqualified_at' => now()]);
    expect(fn () => $ppdb->resetDecision($disqualified, 'Alasan sah', $this->admin))
        ->toThrow(ValidationException::class);
});

test('resetDecision menolak gelombang non-staged dan gelombang staged yang sudah diumumkan serentak', function (): void {
    $ppdb = app(PpdbService::class);

    // 1. Gelombang non-staged (legacy) ditolak
    $legacyWave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => $this->wave->academic_year_id,
        'name' => 'Gelombang Legacy',
        'quota' => 5,
        'form_fee' => 100000,
        'flow' => PpdbFlow::Legacy,
        'is_active' => true,
    ]);
    $legacyApplicant = ($this->makeApplicant)('MI-0008', ['ppdb_wave_id' => $legacyWave->id, 'decision' => 'passed']);
    expect(fn () => $ppdb->resetDecision($legacyApplicant, 'Alasan sah', $this->admin))
        ->toThrow(ValidationException::class, 'Hasil gelombang ini diumumkan serentak; keputusan tidak dapat dikembalikan per pendaftar.');

    // 2. Gelombang staged yang sudah memiliki announced_at (diumumkan serentak) ditolak
    $announcedWave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => $this->wave->academic_year_id,
        'name' => 'Gelombang Staged Serentak',
        'quota' => 5,
        'form_fee' => 100000,
        'flow' => PpdbFlow::Staged,
        'announced_at' => now(),
        'is_active' => true,
    ]);
    $stagedAnnounced = ($this->makeApplicant)('MI-0009', ['ppdb_wave_id' => $announcedWave->id, 'decision' => 'failed']);
    expect(fn () => $ppdb->resetDecision($stagedAnnounced, 'Alasan sah', $this->admin))
        ->toThrow(ValidationException::class, 'Hasil gelombang ini diumumkan serentak; keputusan tidak dapat dikembalikan per pendaftar.');
});

test('kuota gelombang tidak lagi menghitung pendaftar yang di-reset dan portal wali/siswa tidak lagi menampilkan hasil lulus', function (): void {
    $ppdb = app(PpdbService::class);
    $billService = app(PpdbEntranceBillService::class);

    $guardianUser = User::factory()->create();
    $guardianUser->assignRole(Role::Guardian->value);
    $guardian = Guardian::factory()->create(['user_id' => $guardianUser->id, 'phone' => '081234567890']);

    $first = ($this->makeApplicant)('MI-0006', ['parent_phone' => '081234567890', 'guardian_phone' => '081234567890']);
    $second = ($this->makeApplicant)('MI-0007');

    // Kuota gelombang = 1: meluluskan first memenuhi kuota sehingga second ditolak
    $ppdb->score($first, 90, 90, 'passed', 'Lulus', $this->admin);
    expect(fn () => $ppdb->score($second->fresh(), 90, 90, 'passed', 'Lulus', $this->admin))
        ->toThrow(ValidationException::class);

    // Void tagihan & reset keputusan first -> kuota kosong kembali, second bisa diluluskan
    $billService->voidBill($first->fresh()->entranceBill, 'Salah pilih pendaftar', $this->admin);
    $ppdb->resetDecision($first->fresh(), 'Salah pilih pendaftar', $this->admin);

    $ppdb->score($second->fresh(), 90, 90, 'passed', 'Pengganti', $this->admin);
    expect($second->fresh()->decision)->toBe('passed');

    // Portal siswa: pengumuman terkunci (403) dan home tidak tampil lulus / tagihan daftar ulang
    expect($billService->forApplicant($first->fresh(), $first->user))->toBeNull();
    $this->actingAs($first->user)->get(route('student.portal.announcements'))->assertForbidden();
    $this->actingAs($first->user)->get(route('student.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('applicant.access.announcements', false)
        ->where('summary.timeline.2.state', 'now')
        ->where('summary.timeline.4.state', 'upcoming'));

    // Portal wali: kartu anak tidak lagi menampilkan status lulus / tagihan daftar ulang
    $this->actingAs($guardian->user)->get(route('guardian.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('ppdbApplicants.0.announced', false)
        ->where('ppdbApplicants.0.decision', null)
        ->where('ppdbApplicants.0.reregistration_bill', null));
});
