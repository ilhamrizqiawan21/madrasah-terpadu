<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\PpdbStatusNotification;
use App\Services\Ppdb\PpdbSelectionSessionService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Wali memilih jadwal seleksi anak dari beranda wali (permintaan pemilik 2026-12-05),
| tautan notifikasi PPDB untuk wali, dan slot berkas lama yang disembunyikan pada alur bertahap.
*/

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00:00', 'Asia/Makassar'));
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);

    $this->wave = PpdbWave::query()->create([
        'unit_id' => Unit::factory()->create()->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2028-07-01'])->id,
        'name' => 'Gelombang Wali', 'quota' => 20, 'form_fee' => 100000, 'is_active' => true,
    ]);
    $this->sessions = app(PpdbSelectionSessionService::class);
    $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, CarbonImmutable::now()->addDays(10), $this->admin);
    $start = CarbonImmutable::parse('2027-01-09 09:00', 'Asia/Makassar');
    $this->session = $this->sessions->save($this->wave, null, $start, $start->addHours(3), true, $this->admin, 5);

    $this->guardianUser = guardianSessionUser('081255550001');
    $this->applicant = guardianSessionApplicant($this->wave, '081255550001');
});

function guardianSessionUser(string $phone): User
{
    $user = User::factory()->create(['username' => $phone]);
    $user->assignRole(Role::Guardian->value);
    Guardian::factory()->create(['user_id' => $user->id, 'phone' => $phone]);

    return $user;
}

function guardianSessionApplicant(PpdbWave $wave, string $parentPhone, string $status = PpdbApplicant::PAID): PpdbApplicant
{
    $student = User::factory()->create();
    $student->assignRole(Role::Student->value);
    $applicant = new PpdbApplicant;
    $applicant->forceFill([
        'unit_id' => $wave->unit_id, 'ppdb_wave_id' => $wave->id,
        'registration_number' => 'WALI-'.$student->id, 'name' => 'Anak Wali', 'gender' => 'L',
        'status' => $status, 'user_id' => $student->id, 'fee_paid_at' => now(),
        'guardian_type' => 'father', 'parent_phone' => $parentPhone,
    ])->save();

    return $applicant;
}

test('wali memilih jadwal seleksi anak dari portal wali dengan aturan dan audit yang sama', function (): void {
    $this->actingAs($this->guardianUser)
        ->post(route('guardian.ppdb.session.book', $this->applicant), ['date' => '2027-01-05', 'time' => '09:00'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $selected = $this->applicant->fresh()->selectionSession;
    expect($selected->starts_at->toDateTimeString())->toBe('2027-01-05 09:00:00')
        ->and(AuditLog::query()->where('action', 'ppdb.session_booked')->where('user_id', $this->guardianUser->id)->exists())->toBeTrue();

    $this->post(route('guardian.ppdb.session.book', $this->applicant), ['date' => '2027-01-06', 'time' => '09:00'])
        ->assertSessionHasErrors(['session' => 'Jadwal sudah dipilih. Hubungi panitia untuk mengganti.']);
    expect($this->applicant->fresh()->selection_session_id)->toBe($selected->id);
    $this->get(route('guardian.home'))->assertInertia(fn (Assert $page) => $page
        ->where('ppdbApplicants.0.selection.locked', true)
        ->where('ppdbApplicants.0.selection.booking_open', false));
});

test('wali lain tidak dapat memilih jadwal untuk anak yang bukan miliknya', function (): void {
    $stranger = guardianSessionUser('081255550099');

    $this->actingAs($stranger)
        ->post(route('guardian.ppdb.session.book', $this->applicant), ['date' => '2027-01-05', 'time' => '09:00'])
        ->assertNotFound();

    expect($this->applicant->fresh()->selection_session_id)->toBeNull();
});

test('wali ditolak memilih jadwal sebelum formulir lunas', function (): void {
    $unpaid = guardianSessionApplicant($this->wave, '081255550001', PpdbApplicant::REGISTERED);

    $this->actingAs($this->guardianUser)
        ->post(route('guardian.ppdb.session.book', $unpaid), ['date' => '2027-01-05', 'time' => '09:00'])
        ->assertSessionHasErrors('session');

    expect($unpaid->fresh()->selection_session_id)->toBeNull();
});

test('beranda wali memuat jadwal seleksi dan menyembunyikan slot berkas lama pada alur bertahap', function (): void {
    $this->actingAs($this->guardianUser)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ppdbApplicants.0.staged', true)
            ->where('ppdbApplicants.0.requirements_unlocked', false)
            ->where('ppdbApplicants.0.slots', [])
            ->where('ppdbApplicants.0.selection.booking_open', true)
            ->where('ppdbApplicants.0.selection.days.0.date', '2027-01-04')
            ->where('ppdbApplicants.0.selection.days.0.slots.0.status', 'available')
            ->where('ppdbApplicants.0.selection.days.0.slots.0.bookable', true)
            ->where('ppdbApplicants.0.selection.days.4.date', '2027-01-08')
            ->has('ppdbApplicants.0.selection.days.4.slots', 3)
            ->has('ppdbApplicants.0.selection.days', 5));
});

test('tautan notifikasi PPDB ke halaman siswa diarahkan ke halaman wali untuk akun wali', function (): void {
    $student = User::query()->findOrFail($this->applicant->user_id);
    $billing = new PpdbStatusNotification('Lunas', 'Formulir lunas.', '/siswa/tagihan', 'tag-1');
    $home = new PpdbStatusNotification('Jadwal', 'Jadwal tercatat.', route('student.home'), 'tag-2');
    $other = new PpdbStatusNotification('Info', 'Info.', '/ppdb/cek', 'tag-3');

    expect($billing->url($this->guardianUser))->toBe('/wali/tagihan')
        ->and($home->url($this->guardianUser))->toBe('/wali')
        ->and($other->url($this->guardianUser))->toBe('/ppdb/cek')
        ->and($billing->url($student))->toBe('/siswa/tagihan')
        ->and($home->url($student))->toBe(route('student.home'));
});
