<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([Feature::Attendance->value => true], $admin);
    Unit::factory()->create(['code' => 'MI']);
});

function roleUser(RoleEnum $role): User
{
    $u = User::factory()->create();
    $u->assignRole($role->value);

    return $u;
}

test('guru tidak membuka Buku Tamu dan Mesin Sidik Jari; petugas gerbang bisa', function (): void {
    $teacher = roleUser(RoleEnum::Teacher);
    $this->actingAs($teacher)->get(route('admin.guest-book.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.biometric-logs.index'))->assertForbidden();

    $gate = roleUser(RoleEnum::GateOfficer);
    $this->actingAs($gate)->get(route('admin.guest-book.index'))->assertOk();
    $this->actingAs($gate)->get(route('admin.biometric-logs.index'))->assertOk();
    $this->actingAs($gate)->get(route('dashboard'))->assertRedirect(route('gate.index'));
});

test('guru hanya melihat Kalender Sekolah, tidak mengubahnya', function (): void {
    $teacher = roleUser(RoleEnum::Teacher);
    $this->actingAs($teacher)->get(route('admin.attendance.calendar.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->actingAs($teacher)->post(route('admin.attendance.calendar.store'), ['holiday_date' => '2026-12-25', 'title' => 'Libur'])
        ->assertForbidden();
});
