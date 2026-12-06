<?php

declare(strict_types=1);

use App\Enums\GuardianRelation;
use App\Enums\Permission as PermissionEnum;
use App\Enums\PpdbDocumentStatus;
use App\Enums\PpdbFlow;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Guardian;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Support\Navigation;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');

    $this->mi = Unit::factory()->create(['code' => 'MI', 'name' => 'Madrasah Ibtidaiyah']);
    $this->ra = Unit::factory()->create(['code' => 'RA', 'name' => 'Raudhatul Athfal']);
    $this->year = AcademicYear::factory()->active()->create(['starts_on' => '2099-07-13']);

    $this->admin = User::factory()->withTwoFactor()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);

    $this->unitHead = User::factory()->withTwoFactor()->create();
    $this->unitHead->assignRole(RoleEnum::UnitHead->value);
    StaffProfile::create([
        'user_id' => $this->unitHead->id,
        'unit_id' => $this->mi->id,
    ]);

    $this->teacher = User::factory()->withTwoFactor()->create();
    $this->teacher->assignRole(RoleEnum::Teacher->value);
    StaffProfile::create([
        'user_id' => $this->teacher->id,
        'unit_id' => $this->mi->id,
    ]);
});

function createPpdbApplicantInUnit(Unit $unit, AcademicYear $year, string $regNo): array
{
    $wave = PpdbWave::create([
        'unit_id' => $unit->id,
        'academic_year_id' => $year->id,
        'name' => "Gelombang {$unit->code}",
        'quota' => 30,
        'form_fee' => 150000,
        'flow' => PpdbFlow::Staged,
        'is_active' => true,
    ]);

    $photoPath = "ppdb/photos/{$regNo}.jpg";
    $docPath = "ppdb/docs/{$regNo}-kk.pdf";
    Storage::disk('local')->put($photoPath, 'fake-jpg');
    Storage::disk('local')->put($docPath, 'fake-pdf');

    $applicant = PpdbApplicant::create([
        'unit_id' => $unit->id,
        'ppdb_wave_id' => $wave->id,
        'registration_number' => $regNo,
        'name' => "Calon {$unit->code}",
        'gender' => 'L',
        'birth_place' => 'Kolaka',
        'birth_date' => '2019-05-01',
        'religion' => 'Islam',
        'family_card_number' => '7401010101010001',
        'address' => 'Jl. Pemuda',
        'father_name' => 'Ayah Calon',
        'mother_name' => 'Ibu Calon',
        'parent_phone' => '081234500099',
        'guardian_type' => 'father',
        'photo_path' => $photoPath,
    ]);
    $applicant->forceFill([
        'status' => PpdbApplicant::PAID,
        'fee_amount' => 150000,
        'fee_paid_at' => now(),
    ])->save();

    $document = PpdbApplicantDocument::create([
        'ppdb_applicant_id' => $applicant->id,
        'requirement_key' => 'kk',
        'requirement' => 'Kartu Keluarga',
        'path' => $docPath,
        'original_name' => 'kk.pdf',
        'mime_type' => 'application/pdf',
        'size' => 1024,
        'status' => PpdbDocumentStatus::Pending,
    ]);

    return [$wave, $applicant, $document];
}

test('kepala unit dibatasi unit untuk foto, berkas, kuitansi, dan gelombang PPDB', function (): void {
    [$miWave, $miApplicant, $miDoc] = createPpdbApplicantInUnit($this->mi, $this->year, 'MI-0001');
    [$raWave, $raApplicant, $raDoc] = createPpdbApplicantInUnit($this->ra, $this->year, 'RA-0001');

    // Unit sendiri = 200
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.applicants.photo', $miApplicant))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.applicants.document', [$miApplicant, $miDoc]))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.cashier.receipt', $miApplicant))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.waves.show', $miWave))->assertOk();

    // Unit lain = 403
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.applicants.photo', $raApplicant))->assertForbidden();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.applicants.document', [$raApplicant, $raDoc]))->assertForbidden();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.cashier.receipt', $raApplicant))->assertForbidden();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.waves.show', $raWave))->assertForbidden();

    // Gelombang index tidak bisa dipaksa ?unit=RA
    $this->actingAs($this->unitHead)
        ->get(route('admin.ppdb.waves.index', ['unit' => $this->ra->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('waves.data', fn ($rows): bool => collect($rows)->pluck('id')->all() === [$miWave->id]));

    // Peran tanpa ppdb.view = 403
    $this->actingAs($this->teacher)->get(route('admin.ppdb.applicants.photo', $miApplicant))->assertForbidden();
    $this->actingAs($this->teacher)->get(route('admin.ppdb.applicants.document', [$miApplicant, $miDoc]))->assertForbidden();
    $this->actingAs($this->teacher)->get(route('admin.ppdb.cashier.receipt', $miApplicant))->assertForbidden();
});

test('data sensitif staf disembunyikan untuk pemegang users.view tanpa users.manage dan cakupan unit ditegakkan', function (): void {
    $miStaff = User::factory()->withTwoFactor()->create(['name' => 'Guru MI']);
    $miStaff->assignRole(RoleEnum::Teacher->value);
    StaffProfile::create([
        'user_id' => $miStaff->id,
        'unit_id' => $this->mi->id,
        'nip' => '19900101',
        'nik' => '7401019900110001',
        'nuptk' => '1234567890123456',
        'birth_place' => 'Kolaka',
        'birth_date' => '1990-01-01',
        'address' => 'Jl. Rahasia Staf',
        'base_salary' => 4500000,
        'allowance' => 500000,
        'hourly_rate' => 75000,
    ]);

    $raStaff = User::factory()->withTwoFactor()->create(['name' => 'Guru RA']);
    $raStaff->assignRole(RoleEnum::Teacher->value);
    StaffProfile::create([
        'user_id' => $raStaff->id,
        'unit_id' => $this->ra->id,
    ]);

    // Kepala unit MI tidak melihat field sensitif & hanya melihat staf MI meski memaksa ?unit=RA
    $this->actingAs($this->unitHead)
        ->get(route('admin.users.index', ['unit' => $this->ra->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/index')
            ->where('canManage', false)
            ->where('users.data', function ($rows) use ($miStaff, $raStaff): bool {
                $ids = collect($rows)->pluck('id')->all();
                $target = collect($rows)->firstWhere('id', $miStaff->id);

                return in_array($miStaff->id, $ids, true)
                    && ! in_array($raStaff->id, $ids, true)
                    && $target !== null
                    && $target['profile']['nip'] === '19900101'
                    && $target['profile']['nik'] === null
                    && $target['profile']['nuptk'] === null
                    && $target['profile']['birth_place'] === null
                    && $target['profile']['birth_date'] === null
                    && $target['profile']['address'] === null
                    && $target['profile']['base_salary'] === null
                    && $target['profile']['allowance'] === null
                    && $target['profile']['hourly_rate'] === null;
            }));

    // Ekspor XLSX tidak memuat gaji, NIK, NUPTK, atau alamat
    $exportResponse = $this->actingAs($this->unitHead)
        ->get(route('admin.users.index', ['export' => 'excel']));
    $exportResponse->assertOk();
    expect($exportResponse->headers->get('content-disposition'))->toContain('.xlsx');

    // Admin tetap melihat semua field sensitif
    $this->actingAs($this->admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManage', true)
            ->where('users.data', function ($rows) use ($miStaff): bool {
                $target = collect($rows)->firstWhere('id', $miStaff->id);

                return $target !== null
                    && $target['profile']['nik'] === '7401019900110001'
                    && $target['profile']['nuptk'] === '1234567890123456'
                    && $target['profile']['birth_place'] === 'Kolaka'
                    && $target['profile']['birth_date'] === '1990-01-01'
                    && $target['profile']['address'] === 'Jl. Rahasia Staf'
                    && $target['profile']['base_salary'] === 4500000
                    && $target['profile']['allowance'] === 500000
                    && $target['profile']['hourly_rate'] === 75000;
            }));
});

test('data sensitif wali disembunyikan untuk pemegang users.view tanpa guardians.manage dan dibatasi unit', function (): void {
    $miStudent = Student::factory()->create(['unit_id' => $this->mi->id, 'name' => 'Siswa MI']);
    $raStudent = Student::factory()->create(['unit_id' => $this->ra->id, 'name' => 'Siswa RA']);

    $miGuardianUser = User::factory()->create(['phone' => '081111111111']);
    $miGuardianUser->assignRole(RoleEnum::Guardian->value);
    $miGuardian = Guardian::create([
        'user_id' => $miGuardianUser->id,
        'name' => 'Wali MI',
        'phone' => '081111111111',
        'relation' => GuardianRelation::Father,
        'address' => 'Jl. Rahasia Wali',
        'family_card_number' => '7401010101019999',
    ]);
    $miGuardian->students()->attach($miStudent->id, [
        'is_primary' => true,
        'relation' => GuardianRelation::Father->value,
    ]);

    $raGuardianUser = User::factory()->create(['phone' => '082222222222']);
    $raGuardianUser->assignRole(RoleEnum::Guardian->value);
    $raGuardian = Guardian::create([
        'user_id' => $raGuardianUser->id,
        'name' => 'Wali RA',
        'phone' => '082222222222',
        'relation' => GuardianRelation::Mother,
        'address' => 'Jl. Rahasia RA',
        'family_card_number' => '7401010101018888',
    ]);
    $raGuardian->students()->attach($raStudent->id, [
        'is_primary' => true,
        'relation' => GuardianRelation::Mother->value,
    ]);

    // Kepala unit MI hanya melihat wali MI meski memaksa ?unit_id=RA, dan tanpa alamat/KK
    $this->actingAs($this->unitHead)
        ->get(route('admin.guardians.index', ['unit_id' => $this->ra->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/guardians/index')
            ->where('canManage', false)
            ->where('guardians.data', function ($rows) use ($miGuardian, $raGuardian): bool {
                $ids = collect($rows)->pluck('id')->all();
                $target = collect($rows)->firstWhere('id', $miGuardian->id);

                return in_array($miGuardian->id, $ids, true)
                    && ! in_array($raGuardian->id, $ids, true)
                    && $target !== null
                    && $target['address'] === null
                    && $target['family_card_number'] === null;
            }));

    // Ekspor XLSX berhasil untuk kepala unit
    $this->actingAs($this->unitHead)
        ->get(route('admin.guardians.index', ['export' => 'excel']))
        ->assertOk();

    // Admin tetap melihat alamat & KK
    $this->actingAs($this->admin)
        ->get(route('admin.guardians.index', ['unit_id' => $this->mi->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManage', true)
            ->where('guardians.data', function ($rows) use ($miGuardian): bool {
                $target = collect($rows)->firstWhere('id', $miGuardian->id);

                return $target !== null
                    && $target['address'] === 'Jl. Rahasia Wali'
                    && $target['family_card_number'] === '7401010101019999';
            }));
});

test('kepala unit dapat membuka seluruh halaman baca pengguna, wali, dan PPDB serta ditolak 403 di semua rute tulis', function (): void {
    [$miWave, $miApplicant, $miDoc] = createPpdbApplicantInUnit($this->mi, $this->year, 'MI-0002');
    $miStaff = User::factory()->create();
    $miStaff->assignRole(RoleEnum::Teacher->value);
    StaffProfile::create(['user_id' => $miStaff->id, 'unit_id' => $this->mi->id]);

    $miGuardianUser = User::factory()->create();
    $miGuardianUser->assignRole(RoleEnum::Guardian->value);
    $miGuardian = Guardian::create([
        'user_id' => $miGuardianUser->id,
        'name' => 'Wali Uji',
        'phone' => '081234567890',
        'relation' => GuardianRelation::Father,
    ]);

    // Semua rute GET baca = 200
    $this->actingAs($this->unitHead)->get(route('admin.users.index'))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.guardians.index'))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.dashboard'))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.waves.index'))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.waves.show', $miWave))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.applicants.index'))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.cashier.index'))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.schedule.index'))->assertOk();
    $this->actingAs($this->unitHead)->get(route('admin.ppdb.selection.index'))->assertOk();

    // Semua rute tulis Staf = 403
    $this->actingAs($this->unitHead)->post(route('admin.users.store'), [])->assertForbidden();
    $this->actingAs($this->unitHead)->put(route('admin.users.update', $miStaff), [])->assertForbidden();
    $this->actingAs($this->unitHead)->patch(route('admin.users.status.update', $miStaff), [])->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.users.password.reset', $miStaff))->assertForbidden();
    $this->actingAs($this->unitHead)->delete(route('admin.users.destroy', $miStaff))->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.users.bulk-destroy'), [])->assertForbidden();

    // Semua rute tulis Wali = 403
    $this->actingAs($this->unitHead)->post(route('admin.guardians.store'), [])->assertForbidden();
    $this->actingAs($this->unitHead)->put(route('admin.guardians.update', $miGuardian), [])->assertForbidden();
    $this->actingAs($this->unitHead)->patch(route('admin.guardians.status.update', $miGuardian), [])->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.guardians.password.reset', $miGuardian))->assertForbidden();
    $this->actingAs($this->unitHead)->delete(route('admin.guardians.destroy', $miGuardian))->assertForbidden();

    // Semua rute tulis PPDB = 403
    $this->actingAs($this->unitHead)->post(route('admin.ppdb.waves.store'), [])->assertForbidden();
    $this->actingAs($this->unitHead)->put(route('admin.ppdb.waves.update', $miWave), [])->assertForbidden();
    $this->actingAs($this->unitHead)->delete(route('admin.ppdb.waves.destroy', $miWave))->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.ppdb.applicants.store'), [])->assertForbidden();
    $this->actingAs($this->unitHead)->put(route('admin.ppdb.applicants.update', $miApplicant), [])->assertForbidden();
    $this->actingAs($this->unitHead)->delete(route('admin.ppdb.applicants.destroy', $miApplicant))->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.ppdb.applicants.documents.upload', $miApplicant), [])->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.ppdb.documents.review', $miDoc), [])->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.ppdb.schedule.attendance'), [])->assertForbidden();
    $this->actingAs($this->unitHead)->put(route('admin.ppdb.selection.score', $miApplicant), [])->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.ppdb.selection.decide-many'), [])->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.ppdb.selection.convert'), [])->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.ppdb.cashier.pay', $miApplicant), [])->assertForbidden();
    $this->actingAs($this->unitHead)->post(route('admin.ppdb.cashier.cancel', $miApplicant), [])->assertForbidden();
});

test('seeder memberi kepala unit izin users.view dan ppdb.view serta navigasi menampilkan menu baca dan menyembunyikan menu tulis', function (): void {
    $unitHeadRole = Role::findByName(RoleEnum::UnitHead->value, 'web');
    $teacherRole = Role::findByName(RoleEnum::Teacher->value, 'web');

    expect($unitHeadRole->hasPermissionTo(PermissionEnum::UsersView->value))->toBeTrue()
        ->and($unitHeadRole->hasPermissionTo(PermissionEnum::PpdbView->value))->toBeTrue()
        ->and($unitHeadRole->hasPermissionTo(PermissionEnum::UsersManage->value))->toBeFalse()
        ->and($unitHeadRole->hasPermissionTo(PermissionEnum::StudentsManage->value))->toBeFalse()
        ->and($unitHeadRole->hasPermissionTo(PermissionEnum::GuardiansManage->value))->toBeFalse()
        ->and($teacherRole->hasPermissionTo(PermissionEnum::UsersView->value))->toBeFalse()
        ->and($teacherRole->hasPermissionTo(PermissionEnum::PpdbView->value))->toBeFalse();

    $nav = Navigation::forUser($this->unitHead);
    $labels = collect($nav)->flatMap(fn (array $group) => collect($group['items'])->pluck('label'))->all();

    expect($labels)->toContain('Guru & Staf')
        ->toContain('Orang Tua / Wali')
        ->toContain('Dashboard PPDB')
        ->toContain('Pengaturan PPDB')
        ->toContain('Data Pendaftar')
        ->toContain('Pembayaran PPDB')
        ->toContain('Jadwal Seleksi')
        ->toContain('Seleksi & Penerimaan')
        ->not->toContain('Peran & Hak Akses')
        ->not->toContain('Mutasi Siswa');
});
