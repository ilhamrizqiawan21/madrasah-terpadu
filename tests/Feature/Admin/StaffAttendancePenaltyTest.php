<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\StaffAttendancePenalty;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['is_active' => true]);
    $this->admin->assignRole(RoleEnum::Admin->value);
});

test('peran tanpa izin kelola pengguna ditolak 403 di denda dan potongan', function (): void {
    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($teacher)
        ->get(route('admin.staff-penalties.index'))
        ->assertForbidden();
});

test('admin dapat membuat, mengubah, dan menghapus aturan denda dan potongan pegawai', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI', 'is_active' => true]);

    $this->actingAs($this->admin)
        ->post(route('admin.staff-penalties.store'), [
            'unit_id' => $unit->id,
            'name' => 'Terlambat > 15 menit',
            'kind' => 'late',
            'min_minutes' => 15,
            'amount' => 25000,
            'is_active' => true,
        ])
        ->assertRedirect();

    $penalty = StaffAttendancePenalty::query()->firstOrFail();

    // Duplikat nama per unit ditolak
    $this->actingAs($this->admin)
        ->post(route('admin.staff-penalties.store'), [
            'unit_id' => $unit->id,
            'name' => 'Terlambat > 15 menit',
            'kind' => 'late',
            'min_minutes' => 15,
            'amount' => 30000,
            'is_active' => true,
        ])
        ->assertSessionHasErrors('name');

    $this->actingAs($this->admin)
        ->put(route('admin.staff-penalties.update', $penalty), [
            'unit_id' => $unit->id,
            'name' => 'Terlambat > 30 menit',
            'kind' => 'late',
            'min_minutes' => 30,
            'amount' => 50000,
            'is_active' => true,
        ])
        ->assertRedirect();

    expect($penalty->fresh()?->amount)->toBe(50000);

    $this->actingAs($this->admin)
        ->get(route('admin.staff-penalties.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/penalties')
            ->where('penalties.data.0.name', 'Terlambat > 30 menit')
        );

    $this->actingAs($this->admin)
        ->delete(route('admin.staff-penalties.destroy', $penalty))
        ->assertRedirect();

    expect(StaffAttendancePenalty::query()->count())->toBe(0);
});
