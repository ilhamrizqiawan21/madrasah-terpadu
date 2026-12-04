<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Gender;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\DormitoryPlacement;
use App\Models\DormitoryRoom;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Support\Navigation;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['is_active' => true]);
    $this->admin->assignRole(RoleEnum::Admin->value);
});

test('asrama yang dinonaktifkan mengembalikan 404 dan disembunyikan dari menu', function (): void {
    app(FeatureFlags::class)->update([Feature::Dormitory->value => false], $this->admin);
    $this->actingAs($this->admin)
        ->get(route('admin.dormitory.index'))
        ->assertNotFound();

    $items = collect(Navigation::forUser($this->admin))
        ->flatMap(fn (array $group) => $group['items']);

    expect($items->firstWhere('label', 'Kamar Asrama'))->toBeNull();
});

test('peran tanpa izin mengelola siswa ditolak 403 di rute asrama', function (): void {
    app(FeatureFlags::class)->update([Feature::Dormitory->value => true], $this->admin);

    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($teacher)
        ->get(route('admin.dormitory.index'))
        ->assertForbidden();
});

test('admin dapat mengelola kamar asrama dan penempatan siswa serta menolak melebihi kapasitas atau beda gender', function (): void {
    app(FeatureFlags::class)->update([Feature::Dormitory->value => true], $this->admin);

    $unit = Unit::factory()->create(['code' => 'MI', 'is_active' => true]);

    $this->actingAs($this->admin)
        ->post(route('admin.dormitory.rooms.store'), [
            'unit_id' => $unit->id,
            'name' => 'Kamar Putra 01',
            'building' => 'Gedung A',
            'gender' => Gender::Male->value,
            'capacity' => 1,
            'is_active' => true,
        ])
        ->assertRedirect();

    $room = DormitoryRoom::query()->where('name', 'Kamar Putra 01')->firstOrFail();

    $male1 = Student::factory()->for($unit)->create(['gender' => Gender::Male, 'status' => StudentStatus::Active]);
    $male2 = Student::factory()->for($unit)->create(['gender' => Gender::Male, 'status' => StudentStatus::Active]);
    $female = Student::factory()->for($unit)->create(['gender' => Gender::Female, 'status' => StudentStatus::Active]);

    // Beda jenis kelamin ditolak
    $this->actingAs($this->admin)
        ->post(route('admin.dormitory.placements.store', $room), [
            'student_id' => $female->id,
            'placed_on' => '2026-11-28',
        ])
        ->assertSessionHasErrors('student_id');

    // Penempatan pertama berhasil
    $this->actingAs($this->admin)
        ->post(route('admin.dormitory.placements.store', $room), [
            'student_id' => $male1->id,
            'placed_on' => '2026-11-28',
        ])
        ->assertRedirect();

    // Penempatan melebihi kapasitas ditolak
    $this->actingAs($this->admin)
        ->post(route('admin.dormitory.placements.store', $room), [
            'student_id' => $male2->id,
            'placed_on' => '2026-11-28',
        ])
        ->assertSessionHasErrors('dormitory_room_id');

    $placement = DormitoryPlacement::query()->where('student_id', $male1->id)->firstOrFail();

    // Akhiri penempatan -> kapasitas tersedia lagi
    $this->actingAs($this->admin)
        ->post(route('admin.dormitory.placements.end', $placement), [
            'left_on' => '2026-11-29',
        ])
        ->assertRedirect();

    $this->actingAs($this->admin)
        ->post(route('admin.dormitory.placements.store', $room), [
            'student_id' => $male2->id,
            'placed_on' => '2026-11-29',
        ])
        ->assertRedirect();

    $this->actingAs($this->admin)
        ->get(route('admin.dormitory.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dormitory/index')
            ->where('rooms.data.0.name', 'Kamar Putra 01')
            ->where('rooms.data.0.occupied', 1)
            ->where('rooms.meta.total', 1)
        );
});
