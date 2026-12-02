<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create(['name' => '2027/2028']);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'Gelombang 1', 'quota' => 5,
        'form_fee' => 0, 'requirements' => 'KK', 'opens_on' => '2026-12-01', 'closes_on' => '2027-01-31', 'is_active' => true,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function registerOnlineApplicant(array $extra = []): array
{
    test()->post(route('site.ppdb.store'), [
        'ppdb_wave_id' => test()->wave->id, 'name' => 'Ahmad Fauzan', 'gender' => 'L', 'birth_place' => 'Kolaka', 'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1', 'father_name' => 'Ayah Fauzan', 'mother_name' => 'Ibu Fauzan', 'parent_phone' => '081234567890',
        'guardian_type' => 'father', 'consent' => '1', ...$extra,
    ])->assertRedirect(route('site.ppdb.registered'));

    return session('ppdb_registered');
}

test('daftar online membuat akun siswa dengan username nomor pendaftaran dan sandi tampil sekali', function (): void {
    $result = registerOnlineApplicant();

    $applicant = PpdbApplicant::query()->sole();
    $user = User::query()->where('username', PpdbService::studentUsername($applicant->registration_number))->sole();

    expect($result['student_account']['username'])->toBe('siswa.'.strtolower($applicant->registration_number))
        ->and($applicant->user_id)->toBe($user->id)
        ->and($user->hasRole(RoleEnum::Student->value))->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check($result['student_account']['password'], $user->password))->toBeTrue()
        ->and($user->hasAnyRole(RoleEnum::staff()))->toBeFalse();

    $this->get(route('site.ppdb.registered'))->assertOk()->assertSee('Akun calon siswa')->assertSee($result['student_account']['password']);
});

test('siswa masuk lewat nomor pendaftaran, diarahkan ke beranda siswa, dan tidak bisa membuka area staf atau wali', function (): void {
    $result = registerOnlineApplicant();
    $user = User::query()->where('username', $result['student_account']['username'])->sole();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('student.home'));
    $this->actingAs($user)->get(route('student.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('student/home')
        ->where('student', null)
        ->where('applicant.registration_number', $result['registration_number'])
        ->where('applicant.converted', false));
    $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($user)->get(route('guardian.home'))->assertForbidden();
});

test('siswa benar-benar bisa login dengan username dan sandi dari halaman sukses, dan wali tetap bisa masuk dengan NIS anaknya', function (): void {
    $result = registerOnlineApplicant();
    $account = $result['student_account'];

    $this->post(route('login.store'), ['email' => $account['username'], 'password' => $account['password']])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
    expect(auth()->user()->hasRole(RoleEnum::Student->value))->toBeTrue();
    $this->post(route('logout'));

    // Wali masuk dengan NIS anak (ARCHITECTURE §9): akun siswa tidak boleh merebut identitas itu.
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    PpdbApplicant::query()->sole()->forceFill(['status' => PpdbApplicant::PAID, 'decision' => 'passed'])->save();
    app(PpdbService::class)->convert([PpdbApplicant::query()->sole()->id], null, $admin);
    $guardianUser = User::query()->where('username', '081234567890')->sole();
    $guardianUser->forceFill(['password' => 'sandi-wali-uji'])->save();

    $this->post(route('login.store'), ['email' => $result['registration_number'], 'password' => 'sandi-wali-uji'])->assertSessionHasNoErrors();
    expect(auth()->id())->toBe($guardianUser->id);
});

test('beranda siswa hanya untuk peran siswa', function (): void {
    $guardian = User::factory()->create();
    $guardian->assignRole(RoleEnum::Guardian->value);

    $this->actingAs($guardian)->get(route('student.home'))->assertForbidden();
});

test('konversi menautkan akun siswa ke data siswa dan beranda menampilkan NIS dan kelas', function (): void {
    $result = registerOnlineApplicant();
    $user = User::query()->where('username', $result['student_account']['username'])->sole();
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    PpdbApplicant::query()->sole()->forceFill(['status' => PpdbApplicant::PAID, 'decision' => 'passed'])->save();
    $classroom = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-A']);
    app(PpdbService::class)->convert([PpdbApplicant::query()->sole()->id], $classroom->id, $admin);

    $student = Student::query()->where('nis', $result['registration_number'])->sole();
    expect($student->user_id)->toBe($user->id);

    $this->actingAs($user)->get(route('student.home'))->assertInertia(fn (Assert $page) => $page
        ->where('student.nis', $result['registration_number'])
        ->where('student.classroom', '1-A'));
});

test('menghapus pendaftar yang belum membayar ikut menghapus akun siswanya', function (): void {
    $result = registerOnlineApplicant(['name' => 'Calon Hapus']);
    $this->wave->update(['form_fee' => 100000]);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    PpdbApplicant::query()->sole()->forceFill(['status' => PpdbApplicant::REGISTERED])->save();

    app(PpdbService::class)->deleteApplicant(PpdbApplicant::query()->sole(), $admin);

    expect(User::withTrashed()->where('username', PpdbService::studentUsername($result['registration_number']))->exists())->toBeFalse();
});
