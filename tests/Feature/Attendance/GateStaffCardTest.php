<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Enums\StaffGateScanResult;
use App\Models\AuditLog;
use App\Models\GateScan;
use App\Models\StaffAttendance;
use App\Models\StaffCard;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\GateScanService;
use App\Services\Attendance\StaffCardService;
use App\Services\Attendance\StudentCardService;
use App\Services\Features\FeatureFlags;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function gateTestAdmin(): User
{
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    return $admin;
}

function gateTestOfficer(): User
{
    $officer = User::factory()->create(['is_active' => true]);
    $officer->assignRole(RoleEnum::GateOfficer->value);

    return $officer;
}

function gateTestUnit(string $code = 'MI'): Unit
{
    return Unit::factory()->create([
        'code' => $code,
        'attendance_settings' => [
            'check_in_opens_at' => '05:30',
            'late_after' => '07:00',
            'absent_after' => '09:00',
            'check_out_opens_at' => '12:00',
        ],
    ]);
}

function gateTestStaff(string $name, ?Unit $unit = null, ?string $nip = '19900101', string $position = 'Guru Kelas', bool $isActive = true): User
{
    $staff = User::factory()->create(['name' => $name, 'is_active' => $isActive]);
    $staff->assignRole(RoleEnum::Teacher->value);

    StaffProfile::query()->create([
        'user_id' => $staff->id,
        'unit_id' => $unit?->id,
        'nip' => $nip,
        'position' => $position,
    ]);

    return $staff;
}

test('pendaftaran RFID siswa ditolak bila UID masih aktif di kartu pegawai, dan diterima setelah kartu pegawai dicabut', function (): void {
    $admin = gateTestAdmin();
    $staff = gateTestStaff('Ustadz Salman', gateTestUnit(), '19870512');
    $student = Student::factory()->create();

    app(StaffCardService::class)->register($staff, 'AA:11:BB:22', $admin);

    expect(fn () => app(StudentCardService::class)->registerRfid($student, 'aa11bb22', $admin))
        ->toThrow(DomainException::class, 'Ustadz Salman (NIP 19870512)');

    app(StaffCardService::class)->revoke($staff, $admin);

    $studentCard = app(StudentCardService::class)->registerRfid($student, 'AA11BB22', $admin);
    expect($studentCard->student_id)->toBe($student->id);
});

test('scan kartu pegawai di gerbang mencatat source=gate, verified_at kosong, serta mengikuti jam unit (tepat waktu, terlambat, pulang)', function (): void {
    $officer = gateTestOfficer();
    $admin = gateTestAdmin();
    $unit = Unit::factory()->create([
        'code' => 'MTs',
        'attendance_settings' => [
            'check_in_opens_at' => '06:00',
            'late_after' => '07:15',
            'absent_after' => '09:00',
            'check_out_opens_at' => '13:30',
        ],
    ]);

    $staffOnTime = gateTestStaff('Ustadzah Aisyah', $unit, '19910203', 'Wali Kelas');
    $staffLate = gateTestStaff('Ustadz Bilal', $unit, '19920304', 'Guru Mapel');

    $staffCards = app(StaffCardService::class);
    $staffCards->register($staffOnTime, '11:22:33:44', $admin);
    $staffCards->register($staffLate, '55:66:77:88', $admin);

    // 1. Tepat waktu (07:10 <= 07:15 WITA)
    $this->travelTo(CarbonImmutable::parse('2026-12-08 07:10:00', 'Asia/Makassar'));
    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => '11223344'])
        ->assertOk()
        ->assertJsonPath('accepted', true)
        ->assertJsonPath('code', StaffGateScanResult::OnTime->value)
        ->assertJsonPath('student', null)
        ->assertJsonPath('staff.id', $staffOnTime->id)
        ->assertJsonPath('staff.name', 'Ustadzah Aisyah')
        ->assertJsonPath('staff.position', 'Wali Kelas')
        ->assertJsonPath('staff.unit', 'MTs')
        ->assertJsonPath('time_label', '07.10');

    $attOnTime = StaffAttendance::query()->where('user_id', $staffOnTime->id)->sole();
    expect($attOnTime->source)->toBe('gate')
        ->and($attOnTime->status)->toBe('present')
        ->and($attOnTime->verified_at)->toBeNull()
        ->and($attOnTime->verified_by)->toBeNull()
        ->and(GateScan::query()->count())->toBe(0);

    // 2. Scan duplikat dalam jendela duplikat -> tidak menimpa
    $this->travelTo(CarbonImmutable::parse('2026-12-08 07:11:00', 'Asia/Makassar'));
    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => '11:22:33:44'])
        ->assertOk()
        ->assertJsonPath('accepted', false)
        ->assertJsonPath('code', StaffGateScanResult::Duplicate->value)
        ->assertJsonPath('staff.id', $staffOnTime->id);

    // 3. Terlambat (07:25 > 07:15 WITA)
    $this->travelTo(CarbonImmutable::parse('2026-12-08 07:25:00', 'Asia/Makassar'));
    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => '55667788'])
        ->assertOk()
        ->assertJsonPath('accepted', true)
        ->assertJsonPath('code', StaffGateScanResult::Late->value)
        ->assertJsonPath('staff.id', $staffLate->id);

    $attLate = StaffAttendance::query()->where('user_id', $staffLate->id)->sole();
    expect($attLate->source)->toBe('gate')
        ->and($attLate->status)->toBe('late')
        ->and($attLate->verified_at)->toBeNull();

    // 4. Pulang (13:45 >= 13:30 WITA)
    $this->travelTo(CarbonImmutable::parse('2026-12-08 13:45:00', 'Asia/Makassar'));
    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => '11223344'])
        ->assertOk()
        ->assertJsonPath('accepted', true)
        ->assertJsonPath('code', StaffGateScanResult::CheckOut->value)
        ->assertJsonPath('staff.id', $staffOnTime->id);

    expect($attOnTime->fresh()?->check_out_at?->format('H:i'))->toBe('13:45')
        ->and($attOnTime->fresh()?->verified_at)->toBeNull();
});

test('kartu pegawai yang dicabut ditolak dengan pesan sama seperti kartu siswa dan ditawarkan hubungkan ulang untuk yang berizin', function (): void {
    $officer = gateTestOfficer();
    $admin = gateTestAdmin();
    $staff = gateTestStaff('Ustadz Farhan', gateTestUnit());

    app(StaffCardService::class)->register($staff, '04:A1:B2:C3', $admin);
    app(StaffCardService::class)->revoke($staff, $admin);

    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => '04:A1:B2:C3'])
        ->assertOk()
        ->assertJsonPath('accepted', false)
        ->assertJsonPath('code', 'revoked_card')
        ->assertJsonPath('message', 'Kartu ini sudah tidak berlaku (sudah diganti atau dicabut). Gunakan kartu terbaru.')
        ->assertJsonPath('linkable_uid', null);

    $this->actingAs($admin)
        ->postJson(route('gate.scan'), ['token' => '04:A1:B2:C3'])
        ->assertOk()
        ->assertJsonPath('accepted', false)
        ->assertJsonPath('code', 'revoked_card')
        ->assertJsonPath('message', 'Kartu ini sudah tidak berlaku (sudah diganti atau dicabut). Gunakan kartu terbaru.')
        ->assertJsonPath('linkable_uid', '04A1B2C3');

    expect(StaffAttendance::query()->count())->toBe(0);
});

test('akun pegawai nonaktif atau terhapus ditolak di gerbang dengan pesan jelas tanpa mencatat presensi', function (): void {
    $officer = gateTestOfficer();
    $admin = gateTestAdmin();
    $unit = gateTestUnit();

    $inactiveStaff = gateTestStaff('Pegawai Nonaktif', $unit, '1111', 'Staf TU', isActive: false);
    $deletedStaff = gateTestStaff('Pegawai Terhapus', $unit, '2222', 'Guru', isActive: true);

    $cards = app(StaffCardService::class);
    $cards->register($inactiveStaff, 'DE:AD:00:01', $admin);
    $cards->register($deletedStaff, 'DE:AD:00:02', $admin);
    $deletedStaff->delete();

    $this->travelTo(CarbonImmutable::parse('2026-12-08 06:50:00', 'Asia/Makassar'));

    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => 'DEAD0001'])
        ->assertOk()
        ->assertJsonPath('accepted', false)
        ->assertJsonPath('code', 'inactive_staff')
        ->assertJsonPath('staff.id', $inactiveStaff->id);

    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => 'DEAD0002'])
        ->assertOk()
        ->assertJsonPath('accepted', false)
        ->assertJsonPath('code', 'inactive_staff');

    expect(StaffAttendance::query()->count())->toBe(0)
        ->and(GateScan::query()->count())->toBe(0);
});

test('menghubungkan kartu ke pegawai dari gerbang butuh izin users.manage dan memakai StaffCardService::register', function (): void {
    $admin = gateTestAdmin();
    $officer = gateTestOfficer();
    $studentLinker = User::factory()->create(['is_active' => true]);
    $studentLinker->assignRole(RoleEnum::GateOfficer->value);
    $studentLinker->givePermissionTo(PermissionEnum::StudentsManage->value);

    $unit = gateTestUnit();
    $staff = gateTestStaff('Ustadzah Khadijah', $unit, '19930506', 'Guru Tahfidz');
    $student = Student::factory()->create(['unit_id' => $unit->id]);

    // Petugas gerbang biasa & pemegang students.manage saja ditolak mencari/menautkan pegawai (403).
    $this->actingAs($officer)->getJson(route('gate.staff.search', ['q' => 'Khadijah']))->assertForbidden();
    $this->actingAs($officer)->postJson(route('gate.cards.link'), ['staff_id' => $staff->id, 'uid' => '99AABBCC'])->assertForbidden();

    $this->actingAs($studentLinker)
        ->get(route('gate.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canLinkCards', true)
            ->where('canLinkStudents', true)
            ->where('canLinkStaff', false));

    $this->actingAs($studentLinker)->getJson(route('gate.staff.search', ['q' => 'Khadijah']))->assertForbidden();
    $this->actingAs($studentLinker)->postJson(route('gate.cards.link'), ['staff_id' => $staff->id, 'uid' => '99AABBCC'])->assertForbidden();
    // Pemegang students.manage saja tetap bisa menghubungkan ke siswa.
    $this->actingAs($studentLinker)->postJson(route('gate.cards.link'), ['student_id' => $student->id, 'uid' => '1122AABB'])->assertOk();

    // Admin (punya users.manage dan students.manage) bisa melihat opsi siswa + pegawai dan menautkan ke pegawai.
    $this->actingAs($admin)
        ->get(route('gate.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canLinkCards', true)
            ->where('canLinkStudents', true)
            ->where('canLinkStaff', true));

    $this->actingAs($admin)
        ->getJson(route('gate.staff.search', ['q' => '19930506']))
        ->assertOk()
        ->assertJsonPath('data.0.id', $staff->id)
        ->assertJsonPath('data.0.position', 'Guru Tahfidz')
        ->assertJsonPath('data.0.has_rfid', false);

    $this->actingAs($admin)
        ->postJson(route('gate.cards.link'), ['staff_id' => $staff->id, 'uid' => '99:AA:BB:CC'])
        ->assertOk();

    $card = StaffCard::query()->where('user_id', $staff->id)->active()->sole();
    expect($card->token_hash)->toBe(StudentCardService::hashToken('99AABBCC'))
        ->and(AuditLog::query()->where('action', 'staff_card_issued')->where('subject_id', $staff->id)->exists())->toBeTrue();

    // Setelah ditautkan, scan langsung terbaca sebagai presensi pegawai.
    $this->travelTo(CarbonImmutable::parse('2026-12-08 06:45:00', 'Asia/Makassar'));
    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => '99AABBCC'])
        ->assertOk()
        ->assertJsonPath('accepted', true)
        ->assertJsonPath('code', StaffGateScanResult::OnTime->value)
        ->assertJsonPath('staff.id', $staff->id);
});

test('kartu siswa yang dicabut lalu didaftarkan ke pegawai langsung dikenali sebagai kartu pegawai di gerbang', function (): void {
    $admin = gateTestAdmin();
    $officer = gateTestOfficer();
    $unit = gateTestUnit();
    $student = Student::factory()->create(['unit_id' => $unit->id]);
    $staff = gateTestStaff('Ustadz Hamzah', $unit, '19950101');

    app(StudentCardService::class)->registerRfid($student, 'CC:DD:EE:FF', $admin);
    app(StudentCardService::class)->revokeActive($student, $admin);
    app(StaffCardService::class)->register($staff, 'CC:DD:EE:FF', $admin);

    $this->travelTo(CarbonImmutable::parse('2026-12-08 06:40:00', 'Asia/Makassar'));

    $outcome = app(GateScanService::class)->scan('CCDDEEFF', $officer);

    expect($outcome->accepted)->toBeTrue()
        ->and($outcome->student)->toBeNull()
        ->and($outcome->staff?->id)->toBe($staff->id)
        ->and($outcome->code)->toBe(StaffGateScanResult::OnTime->value);
});

test('pegawai tanpa unit memakai jam bawaan, status izin admin tidak ditimpa, dan recentScans memuat scan pegawai', function (): void {
    config()->set('sekolah.attendance.defaults', [
        'check_in_opens_at' => '05:30',
        'late_after' => '07:00',
        'absent_after' => '09:00',
        'check_out_opens_at' => '11:00',
    ]);

    $admin = gateTestAdmin();
    $officer = gateTestOfficer();
    $staff = gateTestStaff('Staf Yayasan', null, '19990001', 'Operator');
    $blockedStaff = gateTestStaff('Staf Izin', null, '19990002', 'Guru');

    $staffCards = app(StaffCardService::class);
    $staffCards->register($staff, '77:88:99:00', $admin);
    $staffCards->register($blockedStaff, '77:88:99:01', $admin);

    StaffAttendance::query()->create([
        'user_id' => $blockedStaff->id,
        'work_date' => '2026-12-08',
        'status' => 'leave',
        'source' => 'manual',
        'verified_at' => now(),
        'verified_by' => $admin->id,
    ]);

    // 06:50 <= 07:00 bawaan -> tepat waktu
    $this->travelTo(CarbonImmutable::parse('2026-12-08 06:50:00', 'Asia/Makassar'));
    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => '77889900'])
        ->assertOk()
        ->assertJsonPath('accepted', true)
        ->assertJsonPath('code', StaffGateScanResult::OnTime->value)
        ->assertJsonPath('staff.unit', 'Yayasan');

    // Pegawai berstatus izin admin tidak ditimpa
    $this->actingAs($officer)
        ->postJson(route('gate.scan'), ['token' => '77889901'])
        ->assertOk()
        ->assertJsonPath('accepted', false)
        ->assertJsonPath('code', StaffGateScanResult::BlockedByAdminStatus->value);

    // Layar gerbang menampilkan pegawai pada scan terakhir hari ini
    $this->actingAs($officer)
        ->get(route('gate.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('recentScans.0.kind', 'staff')
            ->where('recentScans.0.student_name', 'Staf Yayasan')
            ->where('recentScans.0.classroom', 'Operator'));
});

test('pencarian dan penautan pegawai di gerbang menolak akun nonaktif, wali murni, dan pegawai lintas unit terikat', function (): void {
    $admin = gateTestAdmin();
    $unitA = gateTestUnit('MI');
    $unitB = gateTestUnit('MTs');

    $inactiveStaff = gateTestStaff('Nonaktif Cari', $unitA, '101010', 'Staf', isActive: false);
    $guardianOnly = User::factory()->create(['name' => 'Wali Cari', 'is_active' => true]);
    $guardianOnly->assignRole(RoleEnum::Guardian->value);

    $otherUnitStaff = gateTestStaff('Guru Unit B', $unitB, '202020', 'Guru');

    $unitBoundOfficer = User::factory()->create(['is_active' => true]);
    $unitBoundOfficer->assignRole(RoleEnum::GateOfficer->value);
    $unitBoundOfficer->givePermissionTo(PermissionEnum::UsersManage->value);
    StaffProfile::query()->create(['user_id' => $unitBoundOfficer->id, 'unit_id' => $unitA->id]);

    // Pencarian tidak mengembalikan akun nonaktif atau akun wali murni
    $this->actingAs($admin)
        ->getJson(route('gate.staff.search', ['q' => 'Cari']))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Penautan ke pegawai nonaktif atau wali murni ditolak 422
    $this->actingAs($admin)
        ->postJson(route('gate.cards.link'), ['staff_id' => $inactiveStaff->id, 'uid' => '1234ABCD'])
        ->assertStatus(422);

    $this->actingAs($admin)
        ->postJson(route('gate.cards.link'), ['staff_id' => $guardianOnly->id, 'uid' => '1234ABCE'])
        ->assertStatus(422);

    // Petugas terikat unit A yang diberi users.manage ditolak menautkan kartu pegawai unit B
    $this->actingAs($unitBoundOfficer)
        ->postJson(route('gate.cards.link'), ['staff_id' => $otherUnitStaff->id, 'uid' => '1234ABCF'])
        ->assertForbidden();
});

test('fitur Absensi Pegawai nonaktif: kartu pegawai tidak dikenali dan penautan pegawai dari gerbang ditolak', function (): void {
    $admin = gateTestAdmin();
    $staff = gateTestStaff('Ustadz Hamid', gateTestUnit());

    app(StaffCardService::class)->register($staff, '04:D1:E2:F3', $admin);
    app(FeatureFlags::class)->update([Feature::StaffAttendance->value => false], $admin);

    $this->actingAs($admin)
        ->postJson(route('gate.scan'), ['token' => '04:D1:E2:F3'])
        ->assertOk()
        ->assertJsonPath('accepted', false)
        ->assertJsonPath('code', 'unregistered_card')
        ->assertJsonPath('staff', null);

    $this->actingAs($admin)
        ->get(route('gate.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canLinkStaff', false));

    $this->actingAs($admin)->getJson(route('gate.staff.search', ['q' => 'Hamid']))->assertForbidden();
    $this->actingAs($admin)->postJson(route('gate.cards.link'), ['staff_id' => $staff->id, 'uid' => '77AABBCC'])->assertForbidden();

    expect(StaffAttendance::query()->count())->toBe(0);
});
