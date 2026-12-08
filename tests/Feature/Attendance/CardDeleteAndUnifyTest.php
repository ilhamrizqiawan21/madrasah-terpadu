<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentCardKind;
use App\Models\AttendanceDay;
use App\Models\AuditLog;
use App\Models\StaffAttendance;
use App\Models\StaffCard;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentCard;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\GateScanService;
use App\Services\Attendance\StaffCardService;
use App\Services\Attendance\StudentCardService;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function createCardAdmin(): User
{
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    return $admin;
}

function createCardUnit(string $code = 'MI', string $name = 'Madrasah Ibtidaiyah'): Unit
{
    return Unit::factory()->create([
        'code' => $code,
        'name' => $name,
        'attendance_settings' => [
            'check_in_opens_at' => '05:30',
            'late_after' => '07:00',
            'absent_after' => '09:00',
            'check_out_opens_at' => '11:00',
        ],
    ]);
}

function createCardStaff(string $name, ?Unit $unit = null, RoleEnum $role = RoleEnum::Teacher): User
{
    $user = User::factory()->create(['name' => $name, 'is_active' => true]);
    $user->assignRole($role->value);
    StaffProfile::query()->create([
        'user_id' => $user->id,
        'unit_id' => $unit?->id,
    ]);

    return $user;
}

test('tamu dan pengguna tanpa izin ditolak menghapus permanen kartu RFID siswa dan pegawai', function (): void {
    $student = Student::factory()->create();
    $staff = createCardStaff('Ustadz Ali');

    $this->delete(route('admin.students.cards.rfid.destroy', $student))
        ->assertRedirect(route('login'));

    $this->delete(route('admin.staff-cards.rfid.destroy', $staff))
        ->assertRedirect(route('login'));

    $teacher = createCardStaff('Guru Biasa');

    $this->actingAs($teacher)
        ->delete(route('admin.students.cards.rfid.destroy', $student))
        ->assertForbidden();

    $this->actingAs($teacher)
        ->delete(route('admin.staff-cards.rfid.destroy', $staff))
        ->assertForbidden();
});

test('hapus permanen kartu RFID pegawai mematuhi UnitScope dan menolak akun wali', function (): void {
    $unitMi = createCardUnit('MI', 'Madrasah Ibtidaiyah');
    $unitRa = createCardUnit('RA', 'Raudhatul Athfal');

    $unitHead = createCardStaff('Kepala MI', $unitMi, RoleEnum::UnitHead);
    $unitHead->givePermissionTo(Permission::UsersManage->value);

    $staffRa = createCardStaff('Guru RA', $unitRa);
    $admin = createCardAdmin();
    app(StaffCardService::class)->register($staffRa, '11223344', $admin);

    $this->actingAs($unitHead)
        ->delete(route('admin.staff-cards.rfid.destroy', $staffRa))
        ->assertForbidden();

    expect(StaffCard::query()->where('user_id', $staffRa->id)->count())->toBe(1);

    $guardian = User::factory()->create(['is_active' => true]);
    $guardian->assignRole(RoleEnum::Guardian->value);

    $this->actingAs($admin)
        ->delete(route('admin.staff-cards.rfid.destroy', $guardian))
        ->assertNotFound();
});

test('hapus permanen kartu RFID siswa menghapus semua kartu RFID tanpa menyentuh QR atau riwayat presensi', function (): void {
    $admin = createCardAdmin();
    $unit = createCardUnit();
    $student = Student::factory()->create(['unit_id' => $unit->id, 'status' => 'active']);
    $service = app(StudentCardService::class);

    $qr = $service->issueQr($student, $admin);
    $service->registerRfid($student, '04:A1:B2:C3', $admin);
    $service->revokeActive($student, $admin, StudentCardKind::Rfid);
    $service->registerRfid($student, '04:D4:E5:F6', $admin);

    $at = CarbonImmutable::parse('2026-12-08 06:30', 'Asia/Makassar');
    $scanBefore = app(GateScanService::class)->scan('04:D4:E5:F6', $admin, at: $at);
    expect($scanBefore->accepted)->toBeTrue();

    $this->actingAs($admin)
        ->from(route('admin.student-cards.index'))
        ->delete(route('admin.students.cards.rfid.destroy', $student))
        ->assertRedirect(route('admin.student-cards.index'))
        ->assertSessionHasNoErrors();

    expect(StudentCard::query()->where('student_id', $student->id)->where('kind', StudentCardKind::Rfid->value)->count())->toBe(0)
        ->and(StudentCard::query()->where('student_id', $student->id)->where('kind', StudentCardKind::Qr->value)->active()->count())->toBe(1)
        ->and($service->findActiveByRawToken($qr['token']))->not->toBeNull()
        ->and(AttendanceDay::query()->where('student_id', $student->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'student_card_deleted')->where('subject_id', $student->id)->exists())->toBeTrue();

    // Setelah dihapus permanen, kartu fisik di gerbang terbaca sebagai kartu baru (bukan dicabut).
    $afterDelete = $this->actingAs($admin)
        ->postJson(route('gate.scan'), ['token' => '04:D4:E5:F6'])
        ->assertOk();

    $afterDelete->assertJsonPath('code', 'unregistered_card')
        ->assertJsonPath('linkable_uid', '04D4E5F6');
});

test('hapus permanen kartu RFID pegawai membersihkan riwayat kartu tanpa menyentuh absensi dan membuat gerbang membacanya sebagai belum terdaftar', function (): void {
    $admin = createCardAdmin();
    $unit = createCardUnit();
    $staff = createCardStaff('Ustadz Hasan', $unit);
    $service = app(StaffCardService::class);

    $service->register($staff, 'AA:BB:CC:01', $admin);
    $service->revoke($staff, $admin);
    $service->register($staff, 'AA:BB:CC:02', $admin);

    $at = CarbonImmutable::parse('2026-12-08 06:45', 'Asia/Makassar');
    $scanBefore = app(GateScanService::class)->scan('AA:BB:CC:02', $admin, at: $at);
    expect($scanBefore->accepted)->toBeTrue();

    $this->actingAs($admin)
        ->from(route('admin.staff-cards.index'))
        ->delete(route('admin.staff-cards.rfid.destroy', $staff))
        ->assertRedirect(route('admin.staff-cards.index'))
        ->assertSessionHasNoErrors();

    expect(StaffCard::query()->where('user_id', $staff->id)->count())->toBe(0)
        ->and(StaffAttendance::query()->where('user_id', $staff->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'staff_card_deleted')->where('subject_id', $staff->id)->exists())->toBeTrue();

    $afterDelete = $this->actingAs($admin)
        ->postJson(route('gate.scan'), ['token' => 'AA:BB:CC:02'])
        ->assertOk();

    $afterDelete->assertJsonPath('code', 'unregistered_card')
        ->assertJsonPath('linkable_uid', 'AABBCC02');
});

test('halaman Kartu Siswa dan Kartu Pegawai mengirim rfid_status dan mendukung filter dicabut serta belum ada', function (): void {
    $admin = createCardAdmin();
    $unit = createCardUnit();
    $studentActive = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Siswa Aktif', 'status' => 'active']);
    $studentRevoked = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Siswa Dicabut', 'status' => 'active']);
    $studentNone = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Siswa Kosong', 'status' => 'active']);

    $studentCards = app(StudentCardService::class);
    $studentCards->registerRfid($studentActive, '10000001', $admin);
    $studentCards->registerRfid($studentRevoked, '10000002', $admin);
    $studentCards->revokeActive($studentRevoked, $admin, StudentCardKind::Rfid);

    $this->actingAs($admin)
        ->get(route('admin.student-cards.index', ['card_status' => 'revoked']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/student-cards')
            ->has('students.data', 1)
            ->where('students.data.0.id', $studentRevoked->id)
            ->where('students.data.0.rfid_status', 'revoked')
            ->where('students.data.0.rfid_revoked_at', fn (?string $v): bool => $v !== null && $v !== '')
        );

    $this->actingAs($admin)
        ->get(route('admin.student-cards.index', ['card_status' => 'none']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('students.data', 1)
            ->where('students.data.0.id', $studentNone->id)
            ->where('students.data.0.rfid_status', 'none')
        );

    $staffActive = createCardStaff('Pegawai Aktif', $unit);
    $staffRevoked = createCardStaff('Pegawai Dicabut', $unit);
    $staffNone = createCardStaff('Pegawai Kosong', $unit);

    $staffCards = app(StaffCardService::class);
    $staffCards->register($staffActive, '20000001', $admin);
    $staffCards->register($staffRevoked, '20000002', $admin);
    $staffCards->revoke($staffRevoked, $admin);

    $this->actingAs($admin)
        ->get(route('admin.staff-cards.index', ['card_status' => 'revoked']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/staff-cards')
            ->has('staff.data', 1)
            ->where('staff.data.0.id', $staffRevoked->id)
            ->where('staff.data.0.rfid_status', 'revoked')
            ->where('staff.data.0.rfid_revoked_at', fn (?string $v): bool => $v !== null && $v !== '')
        );

    $this->actingAs($admin)
        ->get(route('admin.staff-cards.index', ['card_status' => 'none', 'unit_id' => $unit->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('staff.data', 1)
            ->where('staff.data.0.id', $staffNone->id)
            ->where('staff.data.0.rfid_status', 'none')
        );

    $this->actingAs($admin)
        ->post(route('admin.staff-cards.print-bulk'), ['card_status' => 'revoked'])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('rute lama kartu-rfid mengalihkan ke Kartu Siswa dan navigasi hanya memuat Kartu Siswa serta Kartu Pegawai', function (): void {
    $admin = createCardAdmin();

    $this->actingAs($admin)
        ->get(route('admin.rfid-cards.index', ['search' => 'Fauzan']))
        ->assertRedirect(route('admin.student-cards.index', ['search' => 'Fauzan']));

    $items = collect(Navigation::forUser($admin))
        ->firstWhere('key', 'absensi')['items'] ?? [];

    $routes = collect($items)->pluck('route')->all();

    expect($routes)->toContain('admin.student-cards.index')
        ->toContain('admin.staff-cards.index')
        ->not->toContain('admin.rfid-cards.index')
        ->and(collect($items)->firstWhere('route', 'admin.student-cards.index')['label'])->toBe('Kartu Siswa');
});
