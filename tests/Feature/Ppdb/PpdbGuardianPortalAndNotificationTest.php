<?php

declare(strict_types=1);

use App\Enums\PaymentOrderPurpose;
use App\Enums\PpdbDocumentStatus;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\CashBox;
use App\Models\Classroom;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\PpdbStatusNotification;
use App\Services\Accounting\CashBoxService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Storage::fake('local');
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);

    config()->set('services.midtrans.server_key', 'SB-Mid-server-test-key');
    config()->set('services.midtrans.client_key', 'SB-Mid-client-test-key');
    config()->set('services.midtrans.is_production', false);

    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create([
        'name' => '2027/2028',
        'starts_on' => '2027-07-13',
        'ends_on' => '2027-12-19',
    ]);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => $this->year->id,
        'name' => 'Gelombang 1',
        'quota' => 10,
        'form_fee' => 150000,
        'requirements' => "Kartu Keluarga*\nAkta Kelahiran",
        'opens_on' => '2026-12-01',
        'closes_on' => '2027-01-31',
        'is_active' => true,
    ]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
});

afterEach(fn () => Carbon::setTestNow());

function registerGuardianPpdbChild(string $name, string $phone): PpdbApplicant
{
    return app(PpdbService::class)->registerOnline([
        'ppdb_wave_id' => test()->wave->id,
        'name' => $name,
        'gender' => 'L',
        'birth_place' => 'Kolaka',
        'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1',
        'father_name' => 'Ayah '.$name,
        'mother_name' => 'Ibu '.$name,
        'parent_phone' => $phone,
        'guardian_type' => 'father',
    ], null, [])['applicant'];
}

test('wali melihat kartu PPDB anaknya saja, dapat unggah berkas dan bayar atas nama anak, serta kartu hilang setelah starts_on', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-guardian-ppdb',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-guardian-ppdb',
        ], 201),
    ]);

    $childA = registerGuardianPpdbChild('Anak A', '081211110001');
    $childB = registerGuardianPpdbChild('Anak B', '081211110002');

    $guardianA = User::query()->where('username', '081211110001')->sole();
    $guardianB = User::query()->where('username', '081211110002')->sole();

    // Wali A hanya melihat Anak A.
    $this->actingAs($guardianA)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('ppdbApplicants', 1)
            ->where('ppdbApplicants.0.name', 'Anak A'));

    // Wali A bisa unggah berkas Anak A, ditolak 404 untuk Anak B.
    $this->actingAs($guardianA)
        ->post(route('guardian.ppdb.documents.upload', $childA), [
            'requirement' => 'Kartu Keluarga',
            'document' => UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'),
        ])
        ->assertRedirect();

    $this->actingAs($guardianA)
        ->post(route('guardian.ppdb.documents.upload', $childB), [
            'requirement' => 'Kartu Keluarga',
            'document' => UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'),
        ])
        ->assertNotFound();

    // Wali A bisa bayar biaya formulir Anak A, Wali B tidak bisa membuka order Anak A.
    $this->actingAs($guardianA)
        ->post(route('guardian.ppdb.pay', $childA))
        ->assertRedirect();

    $order = PaymentOrder::query()
        ->where('ppdb_applicant_id', $childA->id)
        ->where('purpose', PaymentOrderPurpose::PpdbFee->value)
        ->sole();

    $this->actingAs($guardianA)
        ->get(route('guardian.ppdb.payment.show', $order))
        ->assertOk();

    $this->actingAs($guardianB)
        ->get(route('guardian.ppdb.payment.show', $order))
        ->assertNotFound();

    // Setelah konversi, kartu tetap tampil selama sebelum starts_on, lalu hilang pada starts_on.
    $childA->forceFill(['status' => PpdbApplicant::PAID, 'decision' => 'passed'])->save();
    $classroom = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-A']);
    app(PpdbService::class)->convert([$childA->id], $classroom->id, $this->admin);

    $this->actingAs($guardianA)
        ->get(route('guardian.home'))
        ->assertInertia(fn (Assert $page) => $page->has('ppdbApplicants', 1));

    Carbon::setTestNow('2027-07-13 08:00:00');

    $this->actingAs($guardianA)
        ->get(route('guardian.home'))
        ->assertInertia(fn (Assert $page) => $page->has('ppdbApplicants', 0));
});

test('notifikasi push terkirim sekali per kejadian untuk verifikasi berkas, pelunasan formulir, dan pengumuman hasil', function (): void {
    Notification::fake();

    $applicant = registerGuardianPpdbChild('Anak Notif', '081211110099');
    $studentUser = User::query()->findOrFail($applicant->user_id);
    $guardianUser = User::query()->where('username', '081211110099')->sole();

    $portal = app(PpdbPortalService::class);
    $doc = $portal->uploadDocument(
        $applicant,
        'Kartu Keluarga',
        UploadedFile::fake()->create('kk.pdf', 100, 'application/pdf'),
        $studentUser,
    );

    // 1. Berkas perlu diperbaiki → 1x ke pendaftar & 1x ke wali.
    $portal->reviewDocument($doc, PpdbDocumentStatus::Revision, 'Foto buram', $this->admin);
    Notification::assertSentToTimes($studentUser, PpdbStatusNotification::class, 1);
    Notification::assertSentToTimes($guardianUser, PpdbStatusNotification::class, 1);

    // 2. Berkas diterima → tambah 1x.
    $portal->reviewDocument($doc, PpdbDocumentStatus::Accepted, null, $this->admin);
    Notification::assertSentToTimes($studentUser, PpdbStatusNotification::class, 2);
    Notification::assertSentToTimes($guardianUser, PpdbStatusNotification::class, 2);

    // 3. Biaya formulir lunas via kasir → tambah 1x.
    app(CashBoxService::class)->ensureDefaults($this->unit->id);
    $cashBox = CashBox::query()->where('unit_id', $this->unit->id)->where('kind', CashBox::KIND_CASH)->firstOrFail();
    app(PpdbService::class)->pay($applicant, $cashBox->id, $this->admin);
    Notification::assertSentToTimes($studentUser, PpdbStatusNotification::class, 3);
    Notification::assertSentToTimes($guardianUser, PpdbStatusNotification::class, 3);

    // 4. Hasil seleksi diumumkan → tambah 1x (umumkan ulang untuk ubah show_scores tidak kirim ganda!).
    app(PpdbService::class)->score($applicant, 85, 85, 'passed', null, $this->admin);
    $portal->announceWave($this->wave, false, '2027-01-10', $this->admin);
    $portal->announceWave($this->wave, true, '2027-01-10', $this->admin);

    Notification::assertSentToTimes($studentUser, PpdbStatusNotification::class, 4);
    Notification::assertSentToTimes($guardianUser, PpdbStatusNotification::class, 4);
});
