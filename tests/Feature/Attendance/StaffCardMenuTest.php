<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Role as RoleEnum;
use App\Models\AuditLog;
use App\Models\StaffCard;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\StudentCardService;
use App\Services\Features\FeatureFlags;
use App\Support\Navigation;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function createMenuStaff(string $name, ?Unit $unit = null, ?string $nip = null, ?string $position = null, RoleEnum $role = RoleEnum::Teacher): User
{
    $user = User::factory()->create(['name' => $name, 'is_active' => true]);
    $user->assignRole($role->value);

    StaffProfile::query()->create([
        'user_id' => $user->id,
        'unit_id' => $unit?->id,
        'nip' => $nip,
        'position' => $position,
    ]);

    return $user;
}

test('tamu dialihkan ke login pada seluruh rute kartu pegawai', function (): void {
    $staff = createMenuStaff('Ustadz Ahmad', nip: '199001');

    $this->get(route('admin.staff-cards.index'))->assertRedirect(route('login'));
    $this->post(route('admin.staff-cards.rfid.register', $staff), ['uid' => 'AABBCCDD'])->assertRedirect(route('login'));
    $this->delete(route('admin.staff-cards.revoke', $staff))->assertRedirect(route('login'));
    $this->post(route('admin.staff-cards.print', $staff))->assertRedirect(route('login'));
    $this->post(route('admin.staff-cards.print-bulk'))->assertRedirect(route('login'));
});

test('peran tanpa izin users.manage ditolak 403 pada seluruh rute kartu pegawai', function (): void {
    $teacher = createMenuStaff('Guru Biasa', nip: '199002');
    $target = createMenuStaff('Guru Target', nip: '199003');

    $this->actingAs($teacher)->get(route('admin.staff-cards.index'))->assertForbidden();
    $this->actingAs($teacher)->post(route('admin.staff-cards.rfid.register', $target), ['uid' => 'AABBCCDD'])->assertForbidden();
    $this->actingAs($teacher)->delete(route('admin.staff-cards.revoke', $target))->assertForbidden();
    $this->actingAs($teacher)->post(route('admin.staff-cards.print', $target))->assertForbidden();
    $this->actingAs($teacher)->post(route('admin.staff-cards.print-bulk'))->assertForbidden();
});

test('admin dapat melihat daftar pegawai tersaring serta daftar, ganti, dan cabut RFID lewat rute', function (): void {
    $unitMi = Unit::factory()->create(['code' => 'MI', 'name' => 'Madrasah Ibtidaiyah']);
    $unitRa = Unit::factory()->create(['code' => 'RA', 'name' => 'Raudhatul Athfal']);

    $admin = User::factory()->create(['name' => 'Admin Utama', 'is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    $staffMi = createMenuStaff('Ustadzah Aminah', $unitMi, '19880101', 'Guru Kelas');
    $staffRa = createMenuStaff('Ustadz Budi', $unitRa, '19890202', 'Kepala RA');

    $guardian = User::factory()->create(['name' => 'Wali Murid', 'is_active' => true]);
    $guardian->assignRole(RoleEnum::Guardian->value);

    // Halaman indeks menyaring wali dan mendukung pencarian nama/NIP serta filter unit.
    $this->actingAs($admin)
        ->get(route('admin.staff-cards.index', ['unit_id' => $unitMi->id, 'search' => '19880101']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/staff-cards')
            ->has('staff.data', 1)
            ->where('staff.data.0.id', $staffMi->id)
            ->where('staff.data.0.nip', '19880101')
            ->where('staff.data.0.position', 'Guru Kelas')
            ->where('staff.data.0.unit', 'MI')
            ->where('staff.data.0.rfid_issued_at', null)
        );

    // Wali murni tidak bisa diakses lewat parameter {staffUser}.
    $this->actingAs($admin)
        ->post(route('admin.staff-cards.rfid.register', $guardian), ['uid' => '11223344'])
        ->assertNotFound();

    // Validasi FormRequest uid 4-40 karakter.
    $this->actingAs($admin)
        ->post(route('admin.staff-cards.rfid.register', $staffMi), ['uid' => '12'])
        ->assertSessionHasErrors('uid');

    // Daftar kartu RFID pertama.
    $this->actingAs($admin)
        ->post(route('admin.staff-cards.rfid.register', $staffMi), ['uid' => '04:A1:B2:C3'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(StaffCard::query()->where('user_id', $staffMi->id)->active()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'staff_card_issued')->where('subject_id', $staffMi->id)->exists())->toBeTrue();

    // Filter status kartu: punya RFID vs belum.
    $this->actingAs($admin)
        ->get(route('admin.staff-cards.index', ['card_status' => 'active']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('staff.data', 1)
            ->where('staff.data.0.id', $staffMi->id)
            ->where('staff.data.0.rfid_issued_at', fn (?string $val): bool => $val !== null && $val !== '')
        );

    $this->actingAs($admin)
        ->get(route('admin.staff-cards.index', ['card_status' => 'none', 'unit_id' => $unitRa->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('staff.data', 1)
            ->where('staff.data.0.id', $staffRa->id)
        );

    // Ganti kartu RFID mencabut kartu lama dan mengaktifkan kartu baru.
    $this->actingAs($admin)
        ->post(route('admin.staff-cards.rfid.register', $staffMi), ['uid' => '55667788'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(StaffCard::query()->where('user_id', $staffMi->id)->count())->toBe(2)
        ->and(StaffCard::query()->where('user_id', $staffMi->id)->active()->count())->toBe(1);

    // Cabut kartu RFID lewat rute DELETE.
    $this->actingAs($admin)
        ->delete(route('admin.staff-cards.revoke', $staffMi))
        ->assertRedirect();

    expect(StaffCard::query()->where('user_id', $staffMi->id)->active()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'staff_card_revoked')->where('subject_id', $staffMi->id)->exists())->toBeTrue();
});

test('UID yang aktif di kartu siswa ditolak dengan galat uid', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    $staff = createMenuStaff('Ustadzah Fatimah', nip: '19910505');
    $student = Student::factory()->create(['name' => 'Zaki Pratama', 'nis' => 'MI-7711']);

    app(StudentCardService::class)->registerRfid($student, 'DE:AD:BE:EF', $admin);

    $this->actingAs($admin)
        ->from(route('admin.staff-cards.index'))
        ->post(route('admin.staff-cards.rfid.register', $staff), ['uid' => 'DEADBEEF'])
        ->assertRedirect(route('admin.staff-cards.index'))
        ->assertSessionHasErrors('uid');

    expect(StaffCard::query()->where('user_id', $staff->id)->count())->toBe(0);
});

test('admin terikat unit dibatasi cakupan unitnya pada daftar, aksi RFID, dan cetak PDF', function (): void {
    $unitMi = Unit::factory()->create(['code' => 'MI', 'name' => 'Madrasah Ibtidaiyah']);
    $unitRa = Unit::factory()->create(['code' => 'RA', 'name' => 'Raudhatul Athfal']);

    $unitHead = createMenuStaff('Kepala MI', $unitMi, '19800101', 'Kepala Unit', RoleEnum::UnitHead);
    $unitHead->givePermissionTo(Permission::UsersManage->value);

    $staffMi = createMenuStaff('Guru MI', $unitMi, '19920101');
    $staffRa = createMenuStaff('Guru RA', $unitRa, '19930101');

    // Hanya melihat pegawai unit MI.
    $this->actingAs($unitHead)
        ->get(route('admin.staff-cards.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('staff.data', 2)
            ->where('filters.unit_id', $unitMi->id)
        );

    // Memaksa filter/aksi ke unit lain ditolak 403.
    $this->actingAs($unitHead)
        ->get(route('admin.staff-cards.index', ['unit_id' => $unitRa->id]))
        ->assertForbidden();

    $this->actingAs($unitHead)
        ->post(route('admin.staff-cards.rfid.register', $staffRa), ['uid' => '11223344'])
        ->assertForbidden();

    $this->actingAs($unitHead)
        ->post(route('admin.staff-cards.print', $staffRa))
        ->assertForbidden();

    $this->actingAs($unitHead)
        ->post(route('admin.staff-cards.print-bulk'), ['user_ids' => [$staffMi->id, $staffRa->id]])
        ->assertForbidden();
});

test('cetak PDF satu pegawai dan massal menghasilkan PDF valid', function (): void {
    Storage::fake('local');

    $unitMi = Unit::factory()->create(['code' => 'MI', 'name' => 'Madrasah Ibtidaiyah']);
    $unitRa = Unit::factory()->create(['code' => 'RA', 'name' => 'Raudhatul Athfal']);

    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    $staffWithPhoto = createMenuStaff('Ustadzah Khadijah', $unitMi, '19870707', 'Wali Kelas 1');
    $photo = UploadedFile::fake()->image('pegawai.jpg', 200, 250);
    $photoPath = $photo->store('staff-photos', 'local');
    $staffWithPhoto->staffProfile?->update(['photo_path' => $photoPath]);

    $staffNoPhoto = createMenuStaff('Ustadz Umar', $unitRa, '19860606', 'Guru Tahfidz');

    $single = $this->actingAs($admin)
        ->post(route('admin.staff-cards.print', $staffWithPhoto));

    $single->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with((string) $single->getContent(), '%PDF-'))->toBeTrue();

    $bulkUnit = $this->actingAs($admin)
        ->post(route('admin.staff-cards.print-bulk'), ['unit_id' => $unitMi->id]);

    $bulkUnit->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with((string) $bulkUnit->getContent(), '%PDF-'))->toBeTrue();

    $bulkSelected = $this->actingAs($admin)
        ->post(route('admin.staff-cards.print-bulk'), ['user_ids' => [$staffWithPhoto->id, $staffNoPhoto->id]]);

    $bulkSelected->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with((string) $bulkSelected->getContent(), '%PDF-'))->toBeTrue();
});

test('navigasi memuat Kartu Pegawai hanya bila izin users.manage dan fitur staff_attendance aktif', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole(RoleEnum::Teacher->value);

    $adminItems = collect(Navigation::forUser($admin))
        ->firstWhere('key', 'absensi')['items'] ?? [];
    $teacherItems = collect(Navigation::forUser($teacher))
        ->firstWhere('key', 'absensi')['items'] ?? [];

    expect(collect($adminItems)->pluck('route')->all())->toContain('admin.staff-cards.index')
        ->and(collect($adminItems)->firstWhere('route', 'admin.staff-cards.index')['label'])->toBe('Kartu Pegawai')
        ->and(collect($teacherItems)->pluck('route')->all())->not->toContain('admin.staff-cards.index');

    app(FeatureFlags::class)->update([Feature::StaffAttendance->value => false], $admin);

    $adminItemsDisabled = collect(Navigation::forUser($admin))
        ->firstWhere('key', 'absensi')['items'] ?? [];

    expect(collect($adminItemsDisabled)->pluck('route')->all())->not->toContain('admin.staff-cards.index');

    $this->actingAs($admin)
        ->get(route('admin.staff-cards.index'))
        ->assertNotFound();
});
