<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Enums\StaffGateScanResult;
use App\Models\AuditLog;
use App\Models\PayrollSlip;
use App\Models\StaffAttendance;
use App\Models\StaffAttendancePenalty;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\AttendanceDeductionCalculator;
use App\Services\Accounting\PayrollService;
use App\Services\Attendance\StaffAttendanceService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('scan gerbang pegawai: tepat waktu, duplikat, di luar jam, terlambat, dan pulang sesuai jam unit', function (): void {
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

    $staffOnTime = User::factory()->create(['name' => 'Guru Tepat', 'is_active' => true]);
    StaffProfile::query()->create(['user_id' => $staffOnTime->id, 'unit_id' => $unit->id, 'position' => 'Guru']);

    $staffLate = User::factory()->create(['name' => 'Guru Terlambat', 'is_active' => true]);
    StaffProfile::query()->create(['user_id' => $staffLate->id, 'unit_id' => $unit->id, 'position' => 'Guru']);

    $service = app(StaffAttendanceService::class);

    // Sebelum jam buka masuk -> di luar jam, tidak menulis baris.
    $early = $service->recordFromGate($staffOnTime, CarbonImmutable::parse('2026-12-08 05:30', 'Asia/Makassar'), $admin);
    expect($early->accepted)->toBeFalse()
        ->and($early->result)->toBe(StaffGateScanResult::OutsideHours)
        ->and(StaffAttendance::query()->where('user_id', $staffOnTime->id)->count())->toBe(0);

    // Masuk tepat waktu (07:10 <= 07:15 WITA).
    $checkInAt = CarbonImmutable::parse('2026-12-08 07:10', 'Asia/Makassar');
    $onTime = $service->recordFromGate($staffOnTime, $checkInAt, $admin);
    expect($onTime->accepted)->toBeTrue()
        ->and($onTime->result)->toBe(StaffGateScanResult::OnTime)
        ->and($onTime->attendance?->status)->toBe('present')
        ->and($onTime->attendance?->source)->toBe('gate')
        ->and($onTime->attendance?->verified_at)->toBeNull()
        ->and($onTime->attendance?->verified_by)->toBeNull()
        ->and($onTime->attendance?->check_in_at?->format('H:i'))->toBe('07:10');

    // Scan duplikat dalam 60 detik diabaikan.
    $dup = $service->recordFromGate($staffOnTime, $checkInAt->addSeconds(60), $admin);
    expect($dup->accepted)->toBeFalse()
        ->and($dup->result)->toBe(StaffGateScanResult::Duplicate);

    // Scan setelah jendela duplikat tapi sebelum jam pulang -> di luar jam.
    $midday = $service->recordFromGate($staffOnTime, CarbonImmutable::parse('2026-12-08 10:00', 'Asia/Makassar'), $admin);
    expect($midday->accepted)->toBeFalse()
        ->and($midday->result)->toBe(StaffGateScanResult::OutsideHours)
        ->and($onTime->attendance?->fresh()?->check_out_at)->toBeNull();

    // Scan pulang sesudah 13:00 WITA.
    $out = $service->recordFromGate($staffOnTime, CarbonImmutable::parse('2026-12-08 13:20', 'Asia/Makassar'), $admin);
    expect($out->accepted)->toBeTrue()
        ->and($out->result)->toBe(StaffGateScanResult::CheckOut)
        ->and($out->attendance?->check_out_at?->format('H:i'))->toBe('13:20')
        ->and($out->attendance?->verified_at)->toBeNull();

    // Masuk terlambat (07:30 > 07:15 WITA), dikirim dengan zona UTC tetap dikonversi ke WITA.
    $lateUtc = CarbonImmutable::parse('2026-12-07 23:30:00', 'UTC'); // = 2026-12-08 07:30 WITA
    $late = $service->recordFromGate($staffLate, $lateUtc, $admin);
    expect($late->accepted)->toBeTrue()
        ->and($late->result)->toBe(StaffGateScanResult::Late)
        ->and($late->attendance?->work_date->toDateString())->toBe('2026-12-08')
        ->and($late->attendance?->status)->toBe('late')
        ->and($late->attendance?->check_in_at?->format('H:i'))->toBe('07:30');
});

test('pegawai tanpa profil atau tanpa unit memakai jam bawaan config sekolah.attendance.defaults', function (): void {
    config()->set('sekolah.attendance.defaults', [
        'check_in_opens_at' => '05:30',
        'late_after' => '07:00',
        'absent_after' => '09:00',
        'check_out_opens_at' => '11:00',
    ]);

    $noProfile = User::factory()->create(['name' => 'Staf Yayasan', 'is_active' => true]);
    $noUnit = User::factory()->create(['name' => 'Staf Tanpa Unit', 'is_active' => true]);
    StaffProfile::query()->create(['user_id' => $noUnit->id, 'unit_id' => null, 'position' => 'Tata Usaha']);

    $service = app(StaffAttendanceService::class);

    // 06:55 <= 07:00 -> tepat waktu
    $res1 = $service->recordFromGate($noProfile, CarbonImmutable::parse('2026-12-08 06:55', 'Asia/Makassar'));
    // 07:05 > 07:00 -> terlambat
    $res2 = $service->recordFromGate($noUnit, CarbonImmutable::parse('2026-12-08 07:05', 'Asia/Makassar'));

    expect($res1->result)->toBe(StaffGateScanResult::OnTime)
        ->and($res1->attendance?->status)->toBe('present')
        ->and($res2->result)->toBe(StaffGateScanResult::Late)
        ->and($res2->attendance?->status)->toBe('late');
});

test('baris status izin, sakit, atau alpa dari admin tidak ditimpa oleh scan gerbang', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $service = app(StaffAttendanceService::class);

    foreach (['leave' => 'izin', 'sick' => 'sakit', 'absent' => 'alpa'] as $status => $label) {
        $staff = User::factory()->create(['name' => "Pegawai {$label}", 'is_active' => true]);
        $service->recordManual($admin, $staff, [
            'work_date' => '2026-12-08',
            'status' => $status,
            'note' => "Catatan {$label}",
        ]);

        $outcome = $service->recordFromGate($staff, CarbonImmutable::parse('2026-12-08 06:45', 'Asia/Makassar'), $admin);

        expect($outcome->accepted)->toBeFalse()
            ->and($outcome->result)->toBe(StaffGateScanResult::BlockedByAdminStatus)
            ->and($outcome->message)->toContain($label)
            ->and($outcome->attendance?->fresh()?->status)->toBe($status)
            ->and($outcome->attendance?->fresh()?->source)->toBe('manual');
    }
});

test('recordManual mengisi verified_at dan verified_by, dan verify menandai baris gerbang dengan audit', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $staffA = User::factory()->create(['is_active' => true]);
    $staffB = User::factory()->create(['is_active' => true]);
    $staffC = User::factory()->create(['is_active' => true]);
    $service = app(StaffAttendanceService::class);

    $manual = $service->recordManual($admin, $staffA, [
        'work_date' => '2026-12-08',
        'status' => 'present',
        'check_in_time' => '06:50',
    ]);
    expect($manual->verified_at)->not->toBeNull()
        ->and($manual->verified_by)->toBe($admin->id);

    $gateB = $service->recordFromGate($staffB, CarbonImmutable::parse('2026-12-08 07:30', 'Asia/Makassar'));
    $gateC = $service->recordFromGate($staffC, CarbonImmutable::parse('2026-12-08 07:40', 'Asia/Makassar'));
    $idB = $gateB->attendance?->id;
    $idC = $gateC->attendance?->id;

    expect($gateB->attendance?->verified_at)->toBeNull()
        ->and($gateC->attendance?->verified_at)->toBeNull();

    // Pengecekan massal hanya mengubah yang belum dicek, + audit.
    $count = $service->verify([(int) $idB, (int) $idC, $manual->id], $admin);
    expect($count)->toBe(2)
        ->and($gateB->attendance?->fresh()?->verified_at)->not->toBeNull()
        ->and($gateB->attendance?->fresh()?->verified_by)->toBe($admin->id)
        ->and($gateC->attendance?->fresh()?->verified_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'staff_attendance.verified')->exists())->toBeTrue();

    // Baris dari persetujuan izin juga langsung tertanda sudah dicek oleh pemutus.
    $leaveStaff = User::factory()->create(['is_active' => true]);
    $leave = $service->submitLeave($leaveStaff, [
        'type' => 'sick',
        'starts_on' => '2026-12-09',
        'ends_on' => '2026-12-09',
        'reason' => 'Demam',
    ]);
    $service->decideLeave($admin, $leave, 'approved');
    $leaveAttendance = StaffAttendance::query()->where('user_id', $leaveStaff->id)->sole();
    expect($leaveAttendance->verified_at)->not->toBeNull()
        ->and($leaveAttendance->verified_by)->toBe($admin->id);

    // Panggil ulang untuk ID yang sudah dicek mengembalikan 0.
    expect($service->verify([(int) $idB, (int) $idC], $admin))->toBe(0);
});

test('baris gerbang tidak memotong gaji sebelum dicek admin, lalu memotong sesudah dicek', function (): void {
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
        'amount' => 25_000,
        'is_active' => true,
    ]);

    $staff = User::factory()->create(['name' => 'Guru Gaji', 'is_active' => true]);
    StaffProfile::query()->create([
        'user_id' => $staff->id,
        'unit_id' => $unit->id,
        'position' => 'Guru',
        'base_salary' => 2_000_000,
        'allowance' => 0,
        'hourly_rate' => 0,
    ]);

    $service = app(StaffAttendanceService::class);
    $calculator = app(AttendanceDeductionCalculator::class);
    $period = CarbonImmutable::parse('2026-12-01', 'Asia/Makassar');

    // Scan gerbang terlambat 30 menit (07:30 > 07:00) -> belum dicek.
    $gate = $service->recordFromGate($staff, CarbonImmutable::parse('2026-12-08 07:30', 'Asia/Makassar'), $admin);
    $attendance = $gate->attendance;
    expect($attendance)->not->toBeNull()
        ->and($attendance?->verified_at)->toBeNull();

    // Sebelum dicek: potongan = 0, slip gaji draf tidak terpotong.
    $before = $calculator->forMonth($staff->id, $unit, $period);
    expect($before['total'])->toBe(0);

    app(PayrollService::class)->generateDrafts($unit->id, $period, $admin);
    $slipBefore = PayrollSlip::query()->sole();
    expect($slipBefore->attendance_deduction)->toBe(0);
    $slipBefore->delete();

    // Setelah dicek admin: potongan = Rp 25.000.
    $service->verify([(int) $attendance?->id], $admin);
    $after = $calculator->forMonth($staff->id, $unit, $period);
    expect($after['total'])->toBe(25_000)
        ->and($after['late'])->toBe(25_000);

    app(PayrollService::class)->generateDrafts($unit->id, $period, $admin);
    $slipAfter = PayrollSlip::query()->sole();
    expect($slipAfter->attendance_deduction)->toBe(25_000);
});

test('migrasi mengisi verified_at = updated_at untuk baris staff_attendances lama', function (): void {
    $user = User::factory()->create(['is_active' => true]);
    $updatedAt = '2026-12-01 08:15:00';

    $id = DB::table('staff_attendances')->insertGetId([
        'user_id' => $user->id,
        'work_date' => '2026-12-01',
        'status' => 'present',
        'source' => 'manual',
        'verified_at' => null,
        'created_at' => $updatedAt,
        'updated_at' => $updatedAt,
    ]);

    // Jalankan logika backfill yang sama seperti migrasi.
    DB::table('staff_attendances')
        ->whereNull('verified_at')
        ->update(['verified_at' => DB::raw('updated_at')]);

    $row = StaffAttendance::query()->findOrFail($id);
    expect($row->verified_at?->format('Y-m-d H:i:s'))->toBe($updatedAt);
});
