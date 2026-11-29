<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\Student;
use App\Models\TransportRoute;
use App\Models\TransportRouteStudent;
use App\Models\TransportVehicle;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function transportUser(RoleEnum $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('admin dapat mengelola armada dan rute antar-jemput beserta peserta', function (): void {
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
    $student = Student::factory()->create(['unit_id' => $unit->id, 'status' => 'active']);
    $admin = transportUser(RoleEnum::Admin);

    $this->actingAs($admin)
        ->post(route('admin.transport-vehicles.store'), [
            'unit_id' => $unit->id,
            'code' => 'BUS-01',
            'plate_number' => 'DT 1234 AB',
            'name' => 'Elf Putih',
            'driver_name' => 'Pak Budi',
            'capacity' => 12,
            'is_active' => true,
        ])
        ->assertRedirect();

    $vehicle = TransportVehicle::query()->where('code', 'BUS-01')->sole();

    $this->actingAs($admin)
        ->post(route('admin.transport-routes.store'), [
            'unit_id' => $unit->id,
            'vehicle_id' => $vehicle->id,
            'name' => 'Rute Utara',
            'pickup_area' => 'Kolaka Kota',
            'departure_time' => '06:00',
            'return_time' => '14:00',
            'monthly_fee' => 150000,
        ])
        ->assertRedirect();

    $route = TransportRoute::query()->where('name', 'Rute Utara')->sole();

    $this->actingAs($admin)
        ->post(route('admin.transport-routes.passengers.store', $route), [
            'student_id' => $student->id,
            'pickup_point' => 'Simpang 4',
        ])
        ->assertRedirect();

    expect(TransportRouteStudent::query()->where('route_id', $route->id)->count())->toBe(1);

    $this->actingAs($admin)
        ->get(route('admin.transport-routes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/facilities/routes')
            ->has('routes.data', 1)
            ->has('routes.data.0.passengers', 1)
        );
});

test('guru ditolak mengakses armada dan rute antar-jemput', function (): void {
    $teacher = transportUser(RoleEnum::Teacher);

    $this->actingAs($teacher)->get(route('admin.transport-vehicles.index'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.transport-routes.index'))->assertForbidden();
});

test('siswa bisa didaftarkan massal ke rute dengan cek kapasitas dan unit', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $other = Unit::factory()->create(['code' => 'RA']);
    $admin = transportUser(RoleEnum::Admin);
    $vehicle = TransportVehicle::query()->create(['unit_id' => $unit->id, 'code' => 'B1', 'plate_number' => 'DT 1', 'name' => 'Bus', 'driver_name' => 'Pak A', 'capacity' => 3, 'is_active' => true]);
    $route = TransportRoute::query()->create(['unit_id' => $unit->id, 'vehicle_id' => $vehicle->id, 'name' => 'Rute A', 'pickup_area' => 'Kota', 'departure_time' => '06:00', 'return_time' => '13:00', 'monthly_fee' => 0, 'is_active' => true]);
    [$a, $b, $c, $d] = Student::factory()->count(4)->create(['unit_id' => $unit->id, 'status' => 'active'])->all();
    $outsider = Student::factory()->create(['unit_id' => $other->id, 'status' => 'active']);
    $url = route('admin.transport-routes.passengers.store', $route);

    $this->actingAs($admin)->post($url, ['student_ids' => [$a->id, $outsider->id]])->assertSessionHasErrors('student_ids');
    $this->actingAs($admin)->post($url, ['student_ids' => [$a->id, $b->id, $c->id, $d->id]])->assertSessionHasErrors('student_ids');
    $this->actingAs($admin)->post($url, ['student_ids' => [$a->id, $b->id], 'pickup_point' => 'Pasar'])->assertSessionHasNoErrors();
    // Yang sudah terdaftar dilewati, sisanya masuk.
    $this->actingAs($admin)->post($url, ['student_ids' => [$a->id, $c->id]])->assertSessionHasNoErrors();

    expect(TransportRouteStudent::query()->where('route_id', $route->id)->pluck('student_id')->sort()->values()->all())
        ->toBe(collect([$a->id, $b->id, $c->id])->sort()->values()->all());
});
