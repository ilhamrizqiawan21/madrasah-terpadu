<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\GuardianRelation;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StudentStatus;
use App\Models\Guardian;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Support\Navigation;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $actor = User::factory()->create(['is_active' => true]);
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $actor);
});

test('tamu dan peran tanpa izin ditolak membuka menu siswa bersaudara', function (): void {
    $guardian = Guardian::factory()->create();

    $this->get('/admin/keuangan/siswa-bersaudara')->assertRedirect(route('login'));
    $this->get("/admin/keuangan/siswa-bersaudara/{$guardian->id}")->assertRedirect(route('login'));

    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole(Role::Teacher->value);

    $this->actingAs($teacher)->get('/admin/keuangan/siswa-bersaudara')->assertForbidden();
    $this->actingAs($teacher)->get("/admin/keuangan/siswa-bersaudara/{$guardian->id}")->assertForbidden();
});

test('admin bendahara pembina dan kepala unit dapat mengakses daftar dan detail siswa bersaudara serta nav memuat menu', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI', 'name' => 'Madrasah Ibtidaiyah']);
    $guardian = Guardian::factory()->create(['name' => 'Ahmad Fauzi', 'phone' => '081200000001']);
    $c1 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Aisyah', 'birth_date' => '2013-01-01', 'status' => StudentStatus::Active]);
    $c2 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Bilal', 'birth_date' => '2015-05-05', 'status' => StudentStatus::Active]);
    $guardian->students()->attach($c1->id, ['relation' => GuardianRelation::Father->value, 'is_primary' => true]);
    $guardian->students()->attach($c2->id, ['relation' => GuardianRelation::Father->value, 'is_primary' => true]);

    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(Role::Admin->value);

    $treasurer = User::factory()->create(['is_active' => true]);
    $treasurer->assignRole(Role::Treasurer->value);

    $unitHead = User::factory()->create(['is_active' => true]);
    $unitHead->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $unitHead->id, 'unit_id' => $unit->id]);

    $advisor = User::factory()->create(['is_active' => true]);
    $advisor->assignRole(Role::FoundationAdvisor->value);

    foreach ([$admin, $treasurer, $unitHead, $advisor] as $actor) {
        expect($actor->can(Permission::SiblingsView->value))->toBeTrue();

        $this->actingAs($actor)
            ->get(route('admin.siblings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/billing/siblings/index')
                ->where('summary.family_count', 1)
                ->has('families.data', 1)
                ->where('families.data.0.primary_guardian_name', 'Ahmad Fauzi'));

        $this->actingAs($actor)
            ->get(route('admin.siblings.show', $guardian->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/billing/siblings/show')
                ->where('family.primary_guardian_name', 'Ahmad Fauzi')
                ->has('family.children', 2));
    }

    $navGroups = collect(Navigation::forUser($unitHead))->keyBy('key');
    $financeItems = collect($navGroups->get('keuangan')['items'] ?? [])->pluck('route')->all();
    expect($financeItems)->toContain('admin.siblings.index');
});

test('filter pencarian unit jumlah anak ekspor dan unit scope pada detail berjalan benar', function (): void {
    $mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI']);
    $mts = Unit::factory()->create(['code' => 'MTs', 'name' => 'MTs']);

    $gMi = Guardian::factory()->create(['name' => 'Wali MI', 'phone' => '081211110001']);
    $m1 = Student::factory()->create(['unit_id' => $mi->id, 'name' => 'Siswa MI 1', 'birth_date' => '2014-01-01', 'status' => StudentStatus::Active]);
    $m2 = Student::factory()->create(['unit_id' => $mi->id, 'name' => 'Siswa MI 2', 'birth_date' => null, 'status' => StudentStatus::Active]);
    $gMi->students()->attach([$m1->id => ['relation' => GuardianRelation::Father->value, 'is_primary' => true], $m2->id => ['relation' => GuardianRelation::Father->value, 'is_primary' => true]]);

    $gMts = Guardian::factory()->create(['name' => 'Wali MTs', 'phone' => '081222220002']);
    $t1 = Student::factory()->create(['unit_id' => $mts->id, 'name' => 'Siswa MTs 1', 'birth_date' => '2011-01-01', 'status' => StudentStatus::Active]);
    $t2 = Student::factory()->create(['unit_id' => $mts->id, 'name' => 'Siswa MTs 2', 'birth_date' => '2012-01-01', 'status' => StudentStatus::Active]);
    $t3 = Student::factory()->create(['unit_id' => $mts->id, 'name' => 'Siswa MTs 3', 'birth_date' => '2013-01-01', 'status' => StudentStatus::Active]);
    $gMts->students()->attach([
        $t1->id => ['relation' => GuardianRelation::Mother->value, 'is_primary' => true],
        $t2->id => ['relation' => GuardianRelation::Mother->value, 'is_primary' => true],
        $t3->id => ['relation' => GuardianRelation::Mother->value, 'is_primary' => true],
    ]);

    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(Role::Admin->value);

    $this->actingAs($admin)
        ->get(route('admin.siblings.index', ['search' => 'MTs', 'children_count' => '3']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('families.data', 1)
            ->where('families.data.0.primary_guardian_name', 'Wali MTs'));

    $this->actingAs($admin)
        ->get(route('admin.siblings.index', ['status' => 'incomplete']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('families.data', 1)
            ->where('families.data.0.primary_guardian_name', 'Wali MI'));

    $this->actingAs($admin)
        ->get(route('admin.siblings.index', ['export' => 'excel']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('admin.siblings.index', ['export' => 'pdf']))
        ->assertOk();

    // Kepala unit MI tidak boleh membuka detail keluarga MTs -> 404
    $miHead = User::factory()->create(['is_active' => true]);
    $miHead->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $miHead->id, 'unit_id' => $mi->id]);

    $this->actingAs($miHead)
        ->get(route('admin.siblings.show', $gMts->id))
        ->assertNotFound();
});

test('menu siswa bersaudara ditolak saat fitur billing nonaktif', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(Role::Admin->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => false], $admin);

    $this->actingAs($admin)->get(route('admin.siblings.index'))->assertNotFound();
});
