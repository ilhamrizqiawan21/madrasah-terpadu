<?php

declare(strict_types=1);

use App\Enums\GuardianRelation;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\PaymentReviewReason;
use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\CashBox;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Payments\MidtransNotificationProcessor;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00', 'Asia/Makassar'));
    Notification::fake();
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->unit = Unit::factory()->create(['code' => 'RA']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);

    $this->spp = FeeType::factory()->create([
        'unit_id' => $this->unit->id,
        'category' => FeeType::CATEGORY_SPP,
        'default_amount' => 250000,
        'is_active' => true,
    ]);

    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2027-07-01'])->id,
        'name' => 'Gelombang 1 RA',
        'quota' => 1,
        'form_fee' => 100000,
        'flow' => PpdbFlow::Staged,
        'opens_on' => '2026-12-01',
        'closes_on' => '2027-06-30',
        'is_active' => true,
    ]);

    app(PpdbEntranceBillService::class)->configureComponents(
        $this->wave,
        [
            'L' => [['name' => 'Uang pangkal', 'amount' => 1000000]],
            'P' => [['name' => 'Uang pangkal', 'amount' => 1000000]],
        ],
        $this->admin,
        $this->spp->id,
        250000,
    );
});

function onlineRegistrationPayload(int $waveId, array $overrides = []): array
{
    return [
        'ppdb_wave_id' => $waveId,
        'name' => 'Calon Uji RA',
        'gender' => 'L',
        'nisn' => '0123456789',
        'birth_place' => 'Kolaka',
        'birth_date' => '2020-05-10',
        'religion' => 'Islam',
        'address' => 'Jl. Pendidikan No. 1',
        'father_name' => 'Ayah Uji',
        'mother_name' => 'Ibu Uji',
        'parent_phone' => '081234567890',
        'guardian_type' => 'father',
        ...$overrides,
    ];
}

test('skenario RA-0001: pendaftar lulus dengan tagihan aktif, order uang pangkal pending, dan formulir sudah dibatalkan berhasil diarsipkan', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-ra', 'redirect_url' => 'https://snap.test/ra'], 201),
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'order_id' => 'PPE-RA0001',
            'status_code' => '200',
            'transaction_status' => 'settlement',
            'gross_amount' => '1250000.00',
            'payment_type' => 'qris',
            'transaction_id' => 'trx-ra-0001',
        ], 200),
    ]);

    $ppdb = app(PpdbService::class);
    $registered = $ppdb->registerOnline(
        onlineRegistrationPayload($this->wave->id),
        UploadedFile::fake()->image('foto.jpg'),
    );
    $applicant = $registered['applicant'];
    $studentUserId = $applicant->user_id;
    $photoPath = $applicant->photo_path;

    // Simpan berkas dokumen pada disk privat untuk memastikan tidak dihapus saat arsip
    $docPath = Storage::disk('local')->putFile('ppdb/documents', UploadedFile::fake()->create('kk.pdf', 20, 'application/pdf'));
    $doc = PpdbApplicantDocument::query()->create([
        'ppdb_applicant_id' => $applicant->id,
        'requirement' => 'KK',
        'path' => $docPath,
        'original_name' => 'kk.pdf',
        'mime_type' => 'application/pdf',
        'size' => 20480,
    ]);

    $box = app(CashBoxService::class)->defaultFor($this->unit->id, CashBox::KIND_CASH);
    $ppdb->pay($applicant, $box->id, $this->admin);
    $ppdb->score($applicant->fresh(), 90, 90, 'passed', 'Lulus', $this->admin);

    $bill = $applicant->fresh()->entranceBill;
    expect($bill)->not->toBeNull();
    $entranceOrder = app(PaymentOrderService::class)->createForPpdbEntrance($bill, $applicant->user);
    $feePendingOrder = PaymentOrder::query()->create([
        'order_id' => 'PPD-TEST-PENDING-01',
        'ppdb_applicant_id' => $applicant->id,
        'purpose' => PaymentOrderPurpose::PpdbFee,
        'gross_amount' => 100000,
        'status' => PaymentOrderStatus::Pending,
        'expires_at' => now()->addDay(),
    ]);

    // Batalkan pembayaran formulir lewat kasir (entri kas dibalik)
    $ppdb->cancelPayment($applicant->fresh(), 'Data pendaftar uji coba', $this->admin);

    // Arsipkan pendaftar
    $ppdb->deleteApplicant($applicant->fresh(), 'Pendaftar uji coba klien', $this->admin);

    $archived = PpdbApplicant::withTrashed()->whereKey($applicant->id)->sole();
    $studentUser = User::withTrashed()->whereKey($studentUserId)->sole();

    expect($archived->trashed())->toBeTrue()
        ->and($archived->deleted_by)->toBe($this->admin->id)
        ->and($archived->delete_reason)->toBe('Pendaftar uji coba klien')
        ->and($archived->user_id)->toBeNull()
        ->and($studentUser->is_active)->toBeFalse()
        ->and($studentUser->username)->toBeNull()
        ->and($bill->fresh()->isVoided())->toBeTrue()
        ->and($entranceOrder->fresh()->status)->toBe(PaymentOrderStatus::Cancelled)
        ->and($feePendingOrder->fresh()->status)->toBe(PaymentOrderStatus::Cancelled)
        ->and(PpdbEntranceBill::query()->whereKey($bill->id)->exists())->toBeTrue()
        ->and(PaymentOrder::query()->whereKey($entranceOrder->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'ppdb.applicant_archived')->where('subject_id', $applicant->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'ppdb.entrance_bill_voided')->where('subject_id', $bill->id)->exists())->toBeTrue()
        ->and(PpdbApplicantDocument::query()->whereKey($doc->id)->exists())->toBeTrue();

    // Berkas foto & dokumen tetap ada di disk
    Storage::disk('local')->assertExists($photoPath);
    Storage::disk('local')->assertExists($docPath);

    // Webhook Midtrans untuk order uang pangkal yang dibatalkan tetap diproses menjadi overpaid tanpa crash
    $processor = app(MidtransNotificationProcessor::class);
    $outcome = DB::transaction(function () use ($processor, $entranceOrder): string {
        $locked = $processor->lockOrderForReconcile($entranceOrder->id);

        return $processor->reconcile($locked);
    });
    expect($outcome)->toBe('paid_overpaid')
        ->and($entranceOrder->fresh()->status)->toBe(PaymentOrderStatus::Paid)
        ->and($entranceOrder->fresh()->review_reason)->toBe(PaymentReviewReason::Overpaid);
});

test('deleteApplicant menolak pendaftar dengan uang diterima, order paid, CONVERTED, alasan kosong, atau lintas unit', function (): void {
    $ppdb = app(PpdbService::class);
    $box = app(CashBoxService::class)->defaultFor($this->unit->id, CashBox::KIND_CASH);

    // 1. Biaya formulir aktif (belum dibatalkan) ditolak
    $paidFee = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id, ['name' => 'Formulir Aktif']), null)['applicant'];
    $ppdb->pay($paidFee, $box->id, $this->admin);
    expect(fn () => $ppdb->deleteApplicant($paidFee->fresh(), 'Hapus', $this->admin))
        ->toThrow(ValidationException::class, 'Gugurkan');

    // 2. Order formulir berstatus paid ditolak
    $paidOrderApplicant = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id, [
        'name' => 'Order Paid',
        'parent_phone' => '081234567891',
    ]), null)['applicant'];
    PaymentOrder::query()->create([
        'order_id' => 'PPD-PAID-ARCHIVE-BLOCK',
        'ppdb_applicant_id' => $paidOrderApplicant->id,
        'purpose' => PaymentOrderPurpose::PpdbFee,
        'gross_amount' => 100000,
        'status' => PaymentOrderStatus::Paid,
        'expires_at' => now()->addDay(),
        'paid_at' => now(),
    ]);
    expect(fn () => $ppdb->deleteApplicant($paidOrderApplicant->fresh(), 'Hapus', $this->admin))
        ->toThrow(ValidationException::class);

    // 3. Tagihan daftar ulang lunas & 4. Pendaftar CONVERTED & 5. Belum bayar
    $paidBillApplicant = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id, [
        'name' => 'Tagihan Lunas',
        'parent_phone' => '081234567892',
    ]), null)['applicant'];
    $converted = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id, [
        'name' => 'Sudah Siswa',
        'parent_phone' => '081234567893',
    ]), null)['applicant'];
    $unpaid = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id, [
        'name' => 'Belum Bayar',
        'parent_phone' => '081234567894',
    ]), null)['applicant'];

    $ppdb->pay($paidBillApplicant, $box->id, $this->admin);
    $ppdb->score($paidBillApplicant->fresh(), 90, 90, 'passed', 'Lulus', $this->admin);
    app(PpdbEntrancePaymentService::class)->payCash($paidBillApplicant->fresh()->entranceBill, $box->id, $this->admin);
    $ppdb->cancelPayment($paidBillApplicant->fresh(), 'Batal formulir saja', $this->admin);
    expect(fn () => $ppdb->deleteApplicant($paidBillApplicant->fresh(), 'Hapus', $this->admin))
        ->toThrow(ValidationException::class);

    // 4. Pendaftar CONVERTED ditolak
    $converted->forceFill(['status' => PpdbApplicant::CONVERTED])->save();
    expect(fn () => $ppdb->deleteApplicant($converted->fresh(), 'Hapus', $this->admin))
        ->toThrow(ValidationException::class);

    // 5. Alasan kosong & lintas unit ditolak
    expect(fn () => $ppdb->deleteApplicant($unpaid->fresh(), '   ', $this->admin))
        ->toThrow(ValidationException::class);

    $otherUnit = Unit::factory()->create(['code' => 'MI']);
    $otherStaff = User::factory()->create();
    $otherStaff->assignRole(Role::Teacher->value);
    $otherStaff->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $otherStaff->id, 'unit_id' => $otherUnit->id]);
    expect(fn () => $ppdb->deleteApplicant($unpaid->fresh(), 'Alasan sah', $otherStaff))
        ->toThrow(AuthorizationException::class);
});

test('pendaftar arsip tidak muncul di daftar, kuota, seleksi, jadwal, kasir, laporan, dashboard, portal, maupun konversi', function (): void {
    $ppdb = app(PpdbService::class);
    $box = app(CashBoxService::class)->defaultFor($this->unit->id, CashBox::KIND_CASH);

    $first = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id, ['name' => 'Arsip Satu']), null)['applicant'];
    $second = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id, [
        'name' => 'Pengganti Dua',
        'parent_phone' => '081234567899',
    ]), null)['applicant'];

    $ppdb->pay($first, $box->id, $this->admin);
    $ppdb->score($first->fresh(), 90, 90, 'passed', 'Lulus', $this->admin);
    $ppdb->cancelPayment($first->fresh(), 'Uji coba', $this->admin);

    $guardianUser = User::query()->where('phone', '081234567890')->sole();
    $studentUser = $first->user;

    // Sebelum diarsipkan kuota penuh (quota=1)
    $ppdb->pay($second, $box->id, $this->admin);
    expect(fn () => $ppdb->score($second->fresh(), 88, 88, 'passed', 'Lulus', $this->admin))
        ->toThrow(ValidationException::class);

    // Arsipkan first
    $ppdb->deleteApplicant($first->fresh(), 'Hapus dari kuota & daftar', $this->admin);

    // Kuota gelombang terbuka kembali untuk second
    $ppdb->score($second->fresh(), 88, 88, 'passed', 'Pengganti', $this->admin);
    expect($second->fresh()->decision)->toBe('passed');

    // Daftar pendaftar, seleksi, kasir, jadwal seleksi, dashboard, laporan tidak menampilkan first
    $this->actingAs($this->admin)->get(route('admin.ppdb.applicants.index'))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('applicants.data', fn ($rows) => collect($rows)->pluck('id')->doesntContain($first->id)));

    $this->actingAs($this->admin)->get(route('admin.ppdb.selection.index'))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('applicants.data', fn ($rows) => collect($rows)->pluck('id')->doesntContain($first->id)));

    $this->actingAs($this->admin)->get(route('admin.ppdb.cashier.index'))
        ->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('unpaid', fn ($rows) => collect($rows)->pluck('id')->doesntContain($first->id))
        ->where('payments', fn ($rows) => collect($rows)->pluck('id')->doesntContain($first->id))
        ->where('entranceBills', fn ($rows) => collect($rows)->pluck('registration_number')->doesntContain($first->registration_number)));

    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', ['tab' => 'unassigned']))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('participants', fn ($rows) => collect($rows)->pluck('id')->doesntContain($first->id)));

    $this->actingAs($this->admin)->get(route('admin.ppdb.dashboard'))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('stats.total', 1));

    $this->actingAs($this->admin)->get(route('admin.ppdb.report'))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.registered', 1));

    // Portal siswa & wali tidak lagi menemukan pendaftar arsip
    expect(app(PpdbPortalService::class)->applicantForStudentUser($studentUser->fresh()))->toBeNull()
        ->and(app(PpdbPortalService::class)->applicantsForGuardian($guardianUser->fresh()))->toHaveCount(0);

    // Konversi pendaftar arsip ditolak
    expect(fn () => $ppdb->convert([$first->id], null, $this->admin))
        ->toThrow(ValidationException::class);
});

test('daftar lagi dengan nomor HP, NISN, dan nama sama berhasil setelah arsip tanpa memakai ulang nomor pendaftaran', function (): void {
    $ppdb = app(PpdbService::class);

    $first = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id), null);
    $firstApplicant = $first['applicant'];
    $firstRegNo = $firstApplicant->registration_number;

    $ppdb->deleteApplicant($firstApplicant, 'Daftar ulang salah input', $this->admin);

    // Daftar online lagi dengan nomor HP, NISN, nama, tanggal lahir yang sama persis
    $second = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id), null);
    $secondApplicant = $second['applicant'];

    expect($secondApplicant->id)->not->toBe($firstApplicant->id)
        ->and($secondApplicant->registration_number)->not->toBe($firstRegNo)
        ->and($secondApplicant->parent_phone)->toBe('081234567890')
        ->and($secondApplicant->nisn)->toBe('0123456789')
        ->and($secondApplicant->user->is_active)->toBeTrue();

    $newGuardianUser = User::query()->where('phone', '081234567890')->sole();
    expect($newGuardianUser->is_active)->toBeTrue();
});

test('akun wali yang punya anak lain atau akun staf tidak dinonaktifkan saat pendaftar diarsipkan', function (): void {
    $ppdb = app(PpdbService::class);

    // Wali sudah punya siswa aktif
    $guardianUser = User::factory()->create(['username' => '081299998888', 'phone' => '081299998888', 'is_active' => true]);
    $guardianUser->assignRole(Role::Guardian->value);
    $guardian = Guardian::factory()->create(['user_id' => $guardianUser->id, 'phone' => '081299998888']);
    $student = Student::factory()->create(['unit_id' => $this->unit->id, 'status' => StudentStatus::Active]);
    $guardian->students()->attach($student->id, ['relation' => GuardianRelation::Father->value, 'is_primary' => true]);

    $applicant = $ppdb->registerOnline(onlineRegistrationPayload($this->wave->id, [
        'name' => 'Adik Siswa',
        'parent_phone' => '081299998888',
    ]), null)['applicant'];

    $ppdb->deleteApplicant($applicant, 'Batal mendaftar', $this->admin);

    $this->actingAs($guardianUser->fresh())->get(route('guardian.home'))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('guardianContext.ppdbChildren', []));

    expect($guardianUser->fresh()->is_active)->toBeTrue()
        ->and($guardianUser->fresh()->phone)->toBe('081299998888')
        ->and($guardian->fresh()->trashed())->toBeFalse();
});
