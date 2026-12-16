<?php

declare(strict_types=1);

use App\Enums\CharacterSource;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\CharacterDimension;
use App\Models\Classroom;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// ADR-083: dimensi karakter boleh dihapus bila belum pernah dinilai; komponennya ikut terhapus.

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    app(FeatureFlags::class)->update([Feature::Attitude->value => true], $this->admin);

    $this->unit = Unit::factory()->create(['code' => 'MI']);
});

function characterDimension(Unit $unit, string $code = 'uji'): CharacterDimension
{
    $dimension = CharacterDimension::query()->create([
        'unit_id' => $unit->id,
        'code' => $code,
        'name' => 'Dimensi '.$code,
        'position' => 1,
        'is_active' => true,
        'description_templates' => [],
    ]);
    $dimension->components()->create(['source' => CharacterSource::TeacherObservation, 'weight' => 100, 'params' => []]);

    return $dimension;
}

function assessDimension(CharacterDimension $dimension): void
{
    $classroom = Classroom::factory()->create(['unit_id' => $dimension->unit_id]);
    $reviewId = DB::table('character_reviews')->insertGetId([
        'classroom_id' => $classroom->id,
        'academic_year_id' => AcademicYear::factory()->create()->id,
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('character_assessments')->insert([
        'character_review_id' => $reviewId,
        'student_id' => Student::factory()->create()->id,
        'character_dimension_id' => $dimension->id,
        'inputs' => '[]',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('deletes an unassessed dimension with its components and records an audit entry', function (): void {
    $dimension = characterDimension($this->unit);

    $this->actingAs($this->admin)
        ->delete(route('admin.settings.character.dimensions.destroy', [$this->unit, $dimension]))
        ->assertRedirect(route('admin.settings.character.edit', ['unit' => 'MI']))
        ->assertSessionHasNoErrors();

    expect(CharacterDimension::query()->whereKey($dimension->id)->exists())->toBeFalse()
        ->and(DB::table('character_components')->where('character_dimension_id', $dimension->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'character.dimension_deleted')->where('subject_id', $dimension->id)->exists())->toBeTrue();
});

it('refuses to delete a dimension that already has student assessments', function (): void {
    $dimension = characterDimension($this->unit);
    assessDimension($dimension);

    $this->actingAs($this->admin)
        ->delete(route('admin.settings.character.dimensions.destroy', [$this->unit, $dimension]))
        ->assertSessionHasErrors('dimension');

    expect(CharacterDimension::query()->whereKey($dimension->id)->exists())->toBeTrue()
        ->and(DB::table('character_components')->where('character_dimension_id', $dimension->id)->count())->toBe(1)
        ->and(DB::table('character_assessments')->where('character_dimension_id', $dimension->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'character.dimension_deleted')->exists())->toBeFalse();
});

it('forbids deleting without the settings permission', function (): void {
    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);
    $dimension = characterDimension($this->unit);

    $this->actingAs($teacher)
        ->delete(route('admin.settings.character.dimensions.destroy', [$this->unit, $dimension]))
        ->assertForbidden();

    expect(CharacterDimension::query()->whereKey($dimension->id)->exists())->toBeTrue();
});

it('rejects a dimension of another unit and unit-bound users outside their unit', function (): void {
    $ra = Unit::factory()->create(['code' => 'RA']);
    $raDimension = characterDimension($ra, 'ra');

    $this->actingAs($this->admin)
        ->delete(route('admin.settings.character.dimensions.destroy', [$this->unit, $raDimension]))
        ->assertNotFound();

    $head = User::factory()->create();
    $head->assignRole(Role::UnitHead->value);
    $head->givePermissionTo(Permission::SettingsManage->value);
    StaffProfile::query()->create(['user_id' => $head->id, 'unit_id' => $this->unit->id]);

    $this->actingAs($head)
        ->delete(route('admin.settings.character.dimensions.destroy', [$ra, $raDimension]))
        ->assertForbidden();

    expect(CharacterDimension::query()->whereKey($raDimension->id)->exists())->toBeTrue();
});

it('tells the page which dimensions can be deleted and why not', function (): void {
    $free = characterDimension($this->unit, 'bebas');
    $used = characterDimension($this->unit, 'dipakai');
    assessDimension($used);

    $this->actingAs($this->admin)
        ->get(route('admin.settings.character.edit', ['unit' => 'MI']))
        ->assertInertia(function (Assert $page) use ($free, $used): void {
            $rows = collect($page->toArray()['props']['dimensions'])->keyBy('id');

            expect($rows[$free->id]['delete_block_reason'])->toBeNull()
                ->and($rows[$used->id]['delete_block_reason'])->toContain('Sudah dipakai');
        });
});
