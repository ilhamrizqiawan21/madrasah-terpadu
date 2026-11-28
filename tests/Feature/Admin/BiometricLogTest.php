<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\BiometricLog;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['is_active' => true]);
    $this->admin->assignRole(RoleEnum::Admin->value);
});

test('peran tanpa izin mengelola presensi ditolak 403 di log biometrik', function (): void {
    $treasurer = User::factory()->create(['is_active' => true]);
    $treasurer->assignRole(RoleEnum::Treasurer->value);

    $this->actingAs($treasurer)
        ->get(route('admin.biometric-logs.index'))
        ->assertForbidden();
});

test('admin dapat mencatat, mengubah status, dan menghapus log biometrik', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI', 'is_active' => true]);

    $this->actingAs($this->admin)
        ->post(route('admin.biometric-logs.store'), [
            'unit_id' => $unit->id,
            'device_name' => 'ZKTeco Gerbang',
            'device_pin' => '1002',
            'person_name' => 'Ustadz Hasan',
            'person_type' => 'staff',
            'scanned_date' => '2026-11-28',
            'scanned_time' => '07:15',
            'direction' => 'in',
            'verify_mode' => 'fingerprint',
        ])
        ->assertRedirect();

    $log = BiometricLog::query()->firstOrFail();

    $this->actingAs($this->admin)
        ->patch(route('admin.biometric-logs.status', $log), [
            'sync_status' => 'matched',
        ])
        ->assertRedirect();

    expect($log->fresh()?->sync_status)->toBe('matched');

    $this->actingAs($this->admin)
        ->get(route('admin.biometric-logs.index', ['search' => 'Hasan']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/biometric-logs')
            ->where('logs.data.0.person_name', 'Ustadz Hasan')
            ->where('logs.data.0.sync_status', 'matched')
        );

    $this->actingAs($this->admin)
        ->delete(route('admin.biometric-logs.destroy', $log))
        ->assertRedirect();

    expect(BiometricLog::query()->count())->toBe(0);
});
