<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function reportUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('admin dapat membuka semua laporan operasional non-keuangan', function (): void {
    $admin = reportUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->get(route('admin.reports.ledger.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/ledger'));

    $this->actingAs($admin)
        ->get(route('admin.reports.staff-attendance.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/staff-attendance'));

    $this->actingAs($admin)
        ->get(route('admin.reports.student-leaves.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/student-leaves'));

    $this->actingAs($admin)
        ->get(route('admin.reports.dormitory.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/dormitory'));

    $this->actingAs($admin)
        ->get(route('admin.reports.library.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/library'));
});

test('wali tidak dapat mengakses laporan operasional', function (): void {
    $guardian = reportUser(RoleEnum::Guardian);

    $this->actingAs($guardian)->get(route('admin.reports.ledger.index'))->assertForbidden();
    $this->actingAs($guardian)->get(route('admin.reports.library.index'))->assertForbidden();
});
