<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function attendanceCardUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('admin dapat membuka halaman kartu rfid dan cetak kartu siswa', function (): void {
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

    Student::factory()->create([
        'unit_id' => $unit->id,
        'name' => 'Ahmad Fauzan',
        'status' => 'active',
    ]);

    $admin = attendanceCardUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->get(route('admin.rfid-cards.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/rfid-cards')
            ->has('students.data', 1)
            ->where('students.data.0.name', 'Ahmad Fauzan')
        );

    $this->actingAs($admin)
        ->get(route('admin.student-cards.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/student-cards')
            ->has('students.data', 1)
            ->has('csrfToken')
        );
});

test('pengguna tanpa izin students.manage ditolak mengakses kartu rfid dan cetak kartu', function (): void {
    $teacher = attendanceCardUser(RoleEnum::Teacher);

    $this->actingAs($teacher)
        ->get(route('admin.rfid-cards.index'))
        ->assertForbidden();

    $this->actingAs($teacher)
        ->get(route('admin.student-cards.index'))
        ->assertForbidden();
});
