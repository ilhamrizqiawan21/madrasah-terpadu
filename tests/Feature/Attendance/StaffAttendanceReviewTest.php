<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Role as RoleEnum;
use App\Models\AuditLog;
use App\Models\StaffAttendance;
use App\Models\StaffAttendancePenalty;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\AttendanceDeductionCalculator;
use App\Services\Attendance\StaffAttendanceService;
use App\Services\Features\FeatureFlags;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function createReviewStaff(string $name, ?Unit $unit = null, RoleEnum $role = RoleEnum::Teacher): User
{
    $user = User::factory()->create(['name' => $name, 'is_active' => true]);
    $user->assignRole($role->value);

    StaffProfile::query()->create([
        'user_id' => $user->id,
        'unit_id' => $unit?->id,
        'position' => 'Guru',
    ]);

    return $user;
}

test('tamu, peran tanpa izin users.manage, dan fitur nonaktif ditolak pada rute cek presensi', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    $teacher = createReviewStaff('Guru Tanpa Izin');
    $gate = app(StaffAttendanceService::class)
        ->recordFromGate($teacher, CarbonImmutable::parse('2026-12-08 07:05', 'Asia/Makassar'));
    $attendanceId = (int) $gate->attendance?->id;

    $this->post(route('admin.staff-attendance.verify'), ['ids' => [$attendanceId]])
        ->assertRedirect(route('login'));

    $this->actingAs($teacher)
        ->post(route('admin.staff-attendance.verify'), ['ids' => [$attendanceId]])
        ->assertForbidden();

    expect($gate->attendance?->fresh()?->verified_at)->toBeNull();

    app(FeatureFlags::class)->update([Feature::StaffAttendance->value => false], $admin);

    $this->actingAs($admin)
        ->post(route('admin.staff-attendance.verify'), ['ids' => [$attendanceId]])
        ->assertNotFound();
});

test('filter belum dicek menyaring baris gerbang yang verified_at kosong dan menampilkan sumber Manual/Gerbang', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    $unit = Unit::factory()->create([
        'code' => 'MI',
        'attendance_settings' => [
            'check_in_opens_at' => '06:00',
            'late_after' => '07:15',
            'absent_after' => '09:00',
            'check_out_opens_at' => '13:00',
        ],
    ]);

    $staffManual = createReviewStaff('Ahmad Manual', $unit);
    $staffGateUnverified = createReviewStaff('Budi Gerbang Belum', $unit);
    $staffGateVerified = createReviewStaff('Citra Gerbang Sudah', $unit);

    $service = app(StaffAttendanceService::class);
    $service->recordManual($admin, $staffManual, [
        'work_date' => '2026-12-08',
        'status' => 'present',
        'check_in_time' => '06:55',
    ]);
    $service->recordFromGate($staffGateUnverified, CarbonImmutable::parse('2026-12-08 07:25', 'Asia/Makassar'), $admin);
    $verifiedGate = $service->recordFromGate($staffGateVerified, CarbonImmutable::parse('2026-12-08 07:00', 'Asia/Makassar'), $admin);
    $service->verify([(int) $verifiedGate->attendance?->id], $admin);

    $this->actingAs($admin)
        ->get(route('admin.staff-attendance.index', ['work_date' => '2026-12-08']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/staff')
            ->where('unverifiedCount', 1)
            ->where('filters.unverified', false)
            ->has('rows.data', 4) // termasuk $admin
        );

    $this->actingAs($admin)
        ->get(route('admin.staff-attendance.index', [
            'work_date' => '2026-12-08',
            'unverified' => '1',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.unverified', true)
            ->has('rows.data', 1)
            ->where('rows.data.0.user_id', $staffGateUnverified->id)
            ->where('rows.data.0.attendance.source', 'gate')
            ->where('rows.data.0.attendance.source_label', 'Gerbang')
            ->where('rows.data.0.attendance.is_verified', false)
        );
});

test('tandai dicek massal hanya menandai baris yang dipilih dan menolak ID lintas unit untuk admin terikat unit', function (): void {
    $unitMi = Unit::factory()->create([
        'code' => 'MI',
        'attendance_settings' => [
            'check_in_opens_at' => '06:00',
            'late_after' => '07:15',
            'absent_after' => '09:00',
            'check_out_opens_at' => '13:00',
        ],
    ]);
    $unitRa = Unit::factory()->create([
        'code' => 'RA',
        'attendance_settings' => [
            'check_in_opens_at' => '06:00',
            'late_after' => '07:15',
            'absent_after' => '09:00',
            'check_out_opens_at' => '13:00',
        ],
    ]);

    $unitHeadMi = createReviewStaff('Kepala MI', $unitMi, RoleEnum::UnitHead);
    $unitHeadMi->givePermissionTo(Permission::UsersManage->value);

    $staffMi1 = createReviewStaff('Guru MI 1', $unitMi);
    $staffMi2 = createReviewStaff('Guru MI 2', $unitMi);
    $staffMi3 = createReviewStaff('Guru MI 3', $unitMi);
    $staffRa = createReviewStaff('Guru RA 1', $unitRa);

    $service = app(StaffAttendanceService::class);
    $at = CarbonImmutable::parse('2026-12-08 07:10', 'Asia/Makassar');

    $attMi1 = $service->recordFromGate($staffMi1, $at)->attendance;
    $attMi2 = $service->recordFromGate($staffMi2, $at)->attendance;
    $attMi3 = $service->recordFromGate($staffMi3, $at)->attendance;
    $attRa = $service->recordFromGate($staffRa, $at)->attendance;

    expect($attMi1)->not->toBeNull()
        ->and($attMi2)->not->toBeNull()
        ->and($attMi3)->not->toBeNull()
        ->and($attRa)->not->toBeNull();

    // Admin terikat unit MI hanya melihat pegawai MI (Kepala MI + 3 guru MI = 4).
    $this->actingAs($unitHeadMi)
        ->get(route('admin.staff-attendance.index', ['work_date' => '2026-12-08']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows.data', 4));

    // Mengirim ID lintas unit (meski dicampur ID unit sendiri) ditolak 403 seluruhnya.
    $this->actingAs($unitHeadMi)
        ->post(route('admin.staff-attendance.verify'), [
            'ids' => [$attMi1?->id, $attRa?->id],
        ])
        ->assertForbidden();

    expect($attMi1?->fresh()?->verified_at)->toBeNull()
        ->and($attRa?->fresh()?->verified_at)->toBeNull();

    // Mengoreksi pegawai lintas unit lewat store juga ditolak 403.
    $this->actingAs($unitHeadMi)
        ->post(route('admin.staff-attendance.store'), [
            'user_id' => $staffRa->id,
            'work_date' => '2026-12-08',
            'status' => 'present',
        ])
        ->assertForbidden();

    // Validasi array ids wajib terisi.
    $this->actingAs($unitHeadMi)
        ->post(route('admin.staff-attendance.verify'), ['ids' => []])
        ->assertSessionHasErrors('ids');

    // Tandai dicek massal 2 dari 3 baris MI -> hanya 2 baris itu yang ditandai.
    $this->actingAs($unitHeadMi)
        ->post(route('admin.staff-attendance.verify'), [
            'ids' => [$attMi1?->id, $attMi2?->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($attMi1?->fresh()?->verified_at)->not->toBeNull()
        ->and($attMi1?->fresh()?->verified_by)->toBe($unitHeadMi->id)
        ->and($attMi2?->fresh()?->verified_at)->not->toBeNull()
        ->and($attMi2?->fresh()?->verified_by)->toBe($unitHeadMi->id)
        ->and($attMi3?->fresh()?->verified_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'staff_attendance.verified')->exists())->toBeTrue();
});

test('koreksi baris gerbang mengisi verified_at dan verified_by serta mempertahankan sumber gerbang', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    $unit = Unit::factory()->create([
        'code' => 'MI',
        'attendance_settings' => [
            'check_in_opens_at' => '06:00',
            'late_after' => '07:15',
            'absent_after' => '09:00',
            'check_out_opens_at' => '13:00',
        ],
    ]);

    $staff = createReviewStaff('Guru Koreksi', $unit);
    $gate = app(StaffAttendanceService::class)
        ->recordFromGate($staff, CarbonImmutable::parse('2026-12-08 07:30', 'Asia/Makassar'));

    expect($gate->attendance?->verified_at)->toBeNull()
        ->and($gate->attendance?->status)->toBe('late');

    $this->actingAs($admin)
        ->post(route('admin.staff-attendance.store'), [
            'user_id' => $staff->id,
            'work_date' => '2026-12-08',
            'status' => 'present',
            'check_in_time' => '07:10',
            'check_out_time' => '14:00',
            'note' => 'Tugas dinas pagi',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $updated = StaffAttendance::query()->findOrFail($gate->attendance?->id);
    expect($updated->status)->toBe('present')
        ->and($updated->source)->toBe('gate')
        ->and($updated->check_in_at?->setTimezone('Asia/Makassar')->format('H:i'))->toBe('07:10')
        ->and($updated->check_out_at?->setTimezone('Asia/Makassar')->format('H:i'))->toBe('14:00')
        ->and($updated->verified_at)->not->toBeNull()
        ->and($updated->verified_by)->toBe($admin->id)
        ->and($updated->note)->toBe('Tugas dinas pagi')
        ->and(AuditLog::query()->where('action', 'staff_attendance.updated')->exists())->toBeTrue();
});

test('rekap absensi pegawai dan ekspor memuat penanda belum dicek', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    $unit = Unit::factory()->create([
        'code' => 'MI',
        'attendance_settings' => [
            'check_in_opens_at' => '06:00',
            'late_after' => '07:15',
            'absent_after' => '09:00',
            'check_out_opens_at' => '13:00',
        ],
    ]);

    $staff = createReviewStaff('Zainab Guru', $unit);
    $service = app(StaffAttendanceService::class);
    $service->recordFromGate($staff, CarbonImmutable::parse('2026-12-08 07:30', 'Asia/Makassar'));
    $service->recordManual($admin, $staff, [
        'work_date' => '2026-12-07',
        'status' => 'present',
        'check_in_time' => '06:50',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.reports.staff-attendance.index', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'search' => 'Zainab',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/reports/staff-attendance')
            ->where('totals.unverified', 1)
            ->where('rows.0.present', 1)
            ->where('rows.0.late', 1)
            ->where('rows.0.unverified', 1)
        );

    $pdf = $this->actingAs($admin)
        ->get(route('admin.reports.staff-attendance.index', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'search' => 'Zainab',
            'export' => 'pdf',
        ]));
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with((string) $pdf->getContent(), '%PDF-'))->toBeTrue();

    $excel = $this->actingAs($admin)
        ->get(route('admin.reports.staff-attendance.index', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'search' => 'Zainab',
            'export' => 'excel',
        ]));
    $excel->assertOk();

    $file = $excel->getFile();
    $reader = new Reader;
    $reader->open($file->getPathname());
    $cells = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $cells[] = array_map(static fn (mixed $v): string => (string) $v, $row->toArray());
        }
        break;
    }
    $reader->close();

    $flat = implode(' | ', array_map(fn (array $r): string => implode(',', $r), $cells));
    expect($flat)->toContain('Belum dicek')
        ->and($flat)->toContain('1 belum dicek');
});

test('potongan gaji berubah setelah baris gerbang ditandai sudah dicek lewat rute verify', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(RoleEnum::Admin->value);

    $unit = Unit::factory()->create([
        'code' => 'MI',
        'attendance_settings' => [
            'check_in_opens_at' => '06:00',
            'late_after' => '07:00',
            'absent_after' => '09:00',
            'check_out_opens_at' => '12:00',
        ],
    ]);

    StaffAttendancePenalty::query()->create([
        'unit_id' => $unit->id,
        'name' => 'Terlambat >= 10 menit',
        'kind' => 'late',
        'min_minutes' => 10,
        'amount' => 30_000,
        'is_active' => true,
    ]);

    $staff = createReviewStaff('Guru Potongan', $unit);
    $gate = app(StaffAttendanceService::class)
        ->recordFromGate($staff, CarbonImmutable::parse('2026-12-08 07:30', 'Asia/Makassar'));

    $calculator = app(AttendanceDeductionCalculator::class);
    $period = CarbonImmutable::parse('2026-12-01', 'Asia/Makassar');

    expect($calculator->forMonth($staff->id, $unit, $period)['total'])->toBe(0);

    $this->actingAs($admin)
        ->post(route('admin.staff-attendance.verify'), [
            'ids' => [(int) $gate->attendance?->id],
        ])
        ->assertRedirect();

    $after = $calculator->forMonth($staff->id, $unit, $period);
    expect($after['total'])->toBe(30_000)
        ->and($after['late'])->toBe(30_000);
});
