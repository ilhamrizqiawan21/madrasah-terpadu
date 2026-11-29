<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\BoardingPass;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function boardingPassUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('admin dapat mencatat izin pulang asrama dan menandai kembali', function (): void {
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

    $student = Student::factory()->create([
        'unit_id' => $unit->id,
        'status' => 'active',
    ]);

    $admin = boardingPassUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->post(route('admin.boarding-passes.store'), [
            'student_id' => $student->id,
            'reason' => 'Acara keluarga',
            'pickup_name' => 'Bapak Ahmad',
            'pickup_relation' => 'Ayah',
            'departure_date' => '2026-11-29',
            'expected_return_date' => '2026-12-01',
        ])
        ->assertRedirect();

    $pass = BoardingPass::query()->where('student_id', $student->id)->sole();
    expect($pass->status)->toBe('out');

    // Tidak bisa membuat izin kedua saat masih berstatus sedang pulang
    $this->actingAs($admin)
        ->post(route('admin.boarding-passes.store'), [
            'student_id' => $student->id,
            'reason' => 'Izin ganda',
            'pickup_name' => 'Ibu Siti',
            'departure_date' => '2026-11-29',
            'expected_return_date' => '2026-11-30',
        ])
        ->assertSessionHasErrors('student_id');

    $this->actingAs($admin)
        ->post(route('admin.boarding-passes.return', $pass))
        ->assertRedirect();

    expect($pass->fresh()?->status)->toBe('returned')
        ->and($pass->fresh()?->returned_at)->not->toBeNull();

    $this->actingAs($admin)
        ->get(route('admin.boarding-passes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dormitory/boarding-passes')
            ->has('passes.data', 1)
            ->where('passes.data.0.status', 'returned')
        );
});

test('pengguna tanpa izin students.manage ditolak mengakses izin pulang asrama', function (): void {
    $this->actingAs(boardingPassUser(RoleEnum::Teacher))
        ->get(route('admin.boarding-passes.index'))
        ->assertForbidden();
});

test('surat izin bisa dicetak dan dicari lewat kode IZN', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $student = Student::factory()->for($unit)->create(['name' => 'Fulan']);
    Student::factory()->for($unit)->create(['name' => 'Lain']);
    $admin = boardingPassUser(RoleEnum::Admin);
    $pass = BoardingPass::query()->create([
        'unit_id' => $unit->id, 'student_id' => $student->id, 'reason' => 'Berobat', 'pickup_name' => 'Ibu',
        'departure_date' => '2026-11-29', 'expected_return_date' => '2026-12-01', 'status' => 'out', 'recorded_by' => $admin->id,
    ]);
    expect($pass->token())->toStartWith('IZN-'.str_pad((string) $pass->id, 5, '0', STR_PAD_LEFT).'-');

    $this->actingAs($admin)->get(route('admin.boarding-passes.pdf', $pass))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($admin)->get(route('admin.boarding-passes.index', ['search' => strtolower($pass->token())]))
        ->assertInertia(fn (Assert $page) => $page->where('passes.data.0.token', $pass->token())->has('passes.data', 1));
    $this->actingAs(boardingPassUser(RoleEnum::Guardian))->get(route('admin.boarding-passes.pdf', $pass))->assertForbidden();
});
