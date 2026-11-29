<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\AuditLog;
use App\Models\Unit;
use App\Models\User;
use App\Support\AttendanceHours;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function attendanceHoursUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('admin dapat melihat daftar jam absensi per unit', function (): void {
    Unit::query()->create([
        'code' => 'MI',
        'name' => 'Madrasah Ibtidaiyah',
        'attendance_settings' => [
            'check_in_opens_at' => '05:30',
            'late_after' => '07:00',
            'absent_after' => '09:00',
            'check_out_opens_at' => '11:00',
        ],
        'is_active' => true,
    ]);

    $this->actingAs(attendanceHoursUser(RoleEnum::Admin))
        ->get(route('admin.attendance-hours.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/hours')
            ->has('units', 1)
            ->where('units.0.code', 'MI')
            ->where('units.0.attendance.late_after', '07:00')
            ->has('defaultAttendance')
        );
});

test('admin dapat memperbarui jam absensi tanpa menghapus hari libur akhir pekan unit', function (): void {
    $unit = Unit::query()->create([
        'code' => 'RA',
        'name' => 'Raudhatul Athfal',
        'attendance_settings' => [
            'check_in_opens_at' => '05:30',
            'late_after' => '07:00',
            'absent_after' => '09:00',
            'check_out_opens_at' => '11:00',
            'weekend_days' => [5, 7],
        ],
        'is_active' => true,
    ]);

    $this->actingAs(attendanceHoursUser(RoleEnum::Admin))
        ->put(route('admin.attendance-hours.update', $unit), [
            'check_in_opens_at' => '06:00',
            'late_after' => '07:15',
            'absent_after' => '09:30',
            'check_out_opens_at' => '10:30',
        ])
        ->assertRedirect();

    $unit->refresh();

    expect($unit->attendance_settings)->toBe([
        'check_in_opens_at' => '06:00',
        'late_after' => '07:15',
        'absent_after' => '09:30',
        'check_out_opens_at' => '10:30',
        'weekend_days' => [5, 7],
    ]);

    $audit = AuditLog::query()
        ->where('subject_type', Unit::class)
        ->where('subject_id', $unit->id)
        ->where('action', 'updated_attendance_hours')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->before['attendance_settings']['late_after'])->toBe('07:00')
        ->and($audit?->after['attendance_settings']['late_after'])->toBe('07:15');
});

test('validasi jam absensi menolak urutan jam yang keliru', function (): void {
    $unit = Unit::query()->create([
        'code' => 'TPQ',
        'name' => 'Taman Pendidikan Al-Quran',
        'attendance_settings' => [
            'check_in_opens_at' => '13:00',
            'late_after' => '14:00',
            'absent_after' => '15:00',
            'check_out_opens_at' => '16:30',
        ],
        'is_active' => true,
    ]);

    $this->actingAs(attendanceHoursUser(RoleEnum::Admin))
        ->put(route('admin.attendance-hours.update', $unit), [
            'check_in_opens_at' => '14:00',
            'late_after' => '13:30',
            'absent_after' => '13:00',
            'check_out_opens_at' => '13:15',
        ])
        ->assertSessionHasErrors(['late_after', 'absent_after', 'check_out_opens_at']);
});

test('pengguna tanpa izin units.manage ditolak mengakses jam absensi', function (): void {
    $unit = Unit::query()->create([
        'code' => 'MI',
        'name' => 'Madrasah Ibtidaiyah',
        'attendance_settings' => [
            'check_in_opens_at' => '05:30',
            'late_after' => '07:00',
            'absent_after' => '09:00',
            'check_out_opens_at' => '11:00',
        ],
        'is_active' => true,
    ]);

    $teacher = attendanceHoursUser(RoleEnum::Teacher);

    $this->actingAs($teacher)
        ->get(route('admin.attendance-hours.index'))
        ->assertForbidden();

    $this->actingAs($teacher)
        ->put(route('admin.attendance-hours.update', $unit), [
            'check_in_opens_at' => '06:00',
            'late_after' => '07:15',
            'absent_after' => '09:30',
            'check_out_opens_at' => '11:00',
        ])
        ->assertForbidden();
});

test('jam khusus per hari disimpan, divalidasi, dan dipakai sesuai tanggal', function (): void {
    $unit = Unit::query()->create([
        'code' => 'MI',
        'name' => 'Madrasah Ibtidaiyah',
        'attendance_settings' => ['check_in_opens_at' => '06:00', 'late_after' => '07:00', 'absent_after' => '09:00', 'check_out_opens_at' => '12:00'],
        'is_active' => true,
    ]);
    $base = ['check_in_opens_at' => '06:00', 'late_after' => '07:00', 'absent_after' => '09:00', 'check_out_opens_at' => '12:00'];
    $admin = attendanceHoursUser(RoleEnum::Admin);

    $this->actingAs($admin)->put(route('admin.attendance-hours.update', $unit), [...$base,
        'day_overrides' => ['5' => ['check_in_opens_at' => '06:00', 'late_after' => '05:00', 'absent_after' => '08:00', 'check_out_opens_at' => '10:00']],
    ])->assertSessionHasErrors('day_overrides.5.late_after');

    $this->actingAs($admin)->put(route('admin.attendance-hours.update', $unit), [...$base,
        'day_overrides' => ['5' => ['check_in_opens_at' => '06:00', 'late_after' => '07:15', 'absent_after' => '08:30', 'check_out_opens_at' => '10:00']],
    ])->assertSessionHasNoErrors();

    $settings = $unit->fresh()->attendance_settings;
    expect(AttendanceHours::forDate($settings, CarbonImmutable::parse('2026-12-04'))['check_out_opens_at'])->toBe('10:00') // Jumat
        ->and(AttendanceHours::forDate($settings, CarbonImmutable::parse('2026-12-03'))['check_out_opens_at'])->toBe('12:00'); // Kamis

    // Mengosongkan jam khusus mengembalikan semua hari ke jam bawaan.
    $this->actingAs($admin)->put(route('admin.attendance-hours.update', $unit), [...$base, 'day_overrides' => []])->assertSessionHasNoErrors();
    expect($unit->fresh()->attendance_settings['day_overrides'])->toBe([]);
});
