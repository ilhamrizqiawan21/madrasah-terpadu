<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\FeatureFlag;
use App\Models\PibChapter;
use App\Models\PibMaterial;
use App\Models\PibScore;
use App\Models\PibSubchapter;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

// ADR-083 / T-2445: kurikulum PIB bisa diubah; hapus hanya bila belum ada nilai di bawahnya.

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    FeatureFlag::query()->updateOrCreate(['key' => Feature::Quran->value], ['enabled' => true]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);

    $this->chapter = PibChapter::query()->create(['name' => 'Thaharah', 'sort_order' => 1]);
    $this->sub = PibSubchapter::query()->create(['pib_chapter_id' => $this->chapter->id, 'name' => 'Wudhu', 'sort_order' => 1]);
    $this->material = PibMaterial::query()->create(['pib_subchapter_id' => $this->sub->id, 'name' => 'Niat', 'weight' => 1, 'sort_order' => 1]);
});

function scorePibMaterial(PibMaterial $material, User $by): PibScore
{
    return PibScore::query()->create([
        'student_id' => Student::factory()->create()->id,
        'pib_material_id' => $material->id,
        'academic_year_id' => AcademicYear::factory()->create()->id,
        'mistakes' => 2,
        'score' => 88,
        'assessed_by' => $by->id,
    ]);
}

it('renames chapters and subchapters and updates material name and weight', function (): void {
    $this->actingAs($this->admin)
        ->put(route('admin.quran.pib.chapters.update', $this->chapter), ['name' => 'Bersuci'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->admin)
        ->put(route('admin.quran.pib.subchapters.update', $this->sub), ['name' => 'Wudu'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->admin)
        ->put(route('admin.quran.pib.materials.update', $this->material), ['name' => 'Niat wudu', 'weight' => 2.5])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($this->chapter->refresh()->name)->toBe('Bersuci')
        ->and($this->sub->refresh()->name)->toBe('Wudu')
        ->and($this->material->refresh()->name)->toBe('Niat wudu')
        ->and((float) $this->material->weight)->toBe(2.5)
        ->and(AuditLog::query()->where('action', 'pib_material.updated')->exists())->toBeTrue();
});

it('deletes an unscored chapter together with its subchapters and materials', function (): void {
    $this->actingAs($this->admin)
        ->delete(route('admin.quran.pib.chapters.destroy', $this->chapter))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(PibChapter::query()->count())->toBe(0)
        ->and(PibSubchapter::query()->count())->toBe(0)
        ->and(PibMaterial::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'pib_chapter.deleted')->exists())->toBeTrue();
});

it('deletes an unscored material only', function (): void {
    $this->actingAs($this->admin)
        ->delete(route('admin.quran.pib.materials.destroy', $this->material))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(PibMaterial::query()->count())->toBe(0)
        ->and(PibSubchapter::query()->count())->toBe(1);
});

it('refuses to delete any node above a scored material and keeps the score', function (string $route, string $node): void {
    $score = scorePibMaterial($this->material, $this->admin);

    $this->actingAs($this->admin)
        ->delete(route($route, $this->{$node}))
        ->assertSessionHasErrors('pib');

    expect(PibScore::query()->whereKey($score->id)->exists())->toBeTrue()
        ->and(PibMaterial::query()->whereKey($this->material->id)->exists())->toBeTrue()
        ->and(PibChapter::query()->whereKey($this->chapter->id)->exists())->toBeTrue();
})->with([
    'chapter' => ['admin.quran.pib.chapters.destroy', 'chapter'],
    'subchapter' => ['admin.quran.pib.subchapters.destroy', 'sub'],
    'material' => ['admin.quran.pib.materials.destroy', 'material'],
]);

it('forbids editing or deleting without quran manage permission', function (): void {
    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);

    $this->actingAs($teacher)
        ->put(route('admin.quran.pib.chapters.update', $this->chapter), ['name' => 'X'])
        ->assertForbidden();
    $this->actingAs($teacher)
        ->delete(route('admin.quran.pib.materials.destroy', $this->material))
        ->assertForbidden();

    expect($this->chapter->refresh()->name)->toBe('Thaharah')
        ->and(PibMaterial::query()->count())->toBe(1);
});

it('marks scored nodes on the page so delete is locked', function (): void {
    $free = PibMaterial::query()->create(['pib_subchapter_id' => $this->sub->id, 'name' => 'Basuh muka', 'weight' => 1, 'sort_order' => 2]);
    scorePibMaterial($this->material, $this->admin);

    $this->actingAs($this->admin)
        ->get(route('admin.quran.pib.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('chapters.0.scored', true)
            ->where('chapters.0.subchapters.0.scored', true)
            ->where('chapters.0.subchapters.0.materials.0.scored', true)
            ->where('chapters.0.subchapters.0.materials.1.id', $free->id)
            ->where('chapters.0.subchapters.0.materials.1.scored', false));
});

it('limits unit-bound managers to PIB chapters of their own unit', function (): void {
    $mi = Unit::factory()->create(['code' => 'MI']);
    $ra = Unit::factory()->create(['code' => 'RA']);
    $raChapter = PibChapter::query()->create(['unit_id' => $ra->id, 'name' => 'Shalat', 'sort_order' => 2]);
    $raSub = PibSubchapter::query()->create(['pib_chapter_id' => $raChapter->id, 'name' => 'Rukun', 'sort_order' => 1]);
    $raMaterial = PibMaterial::query()->create(['pib_subchapter_id' => $raSub->id, 'name' => 'Takbir', 'weight' => 1, 'sort_order' => 1]);
    $miChapter = PibChapter::query()->create(['unit_id' => $mi->id, 'name' => 'Puasa', 'sort_order' => 3]);

    $miStaff = User::factory()->create();
    $miStaff->assignRole(Role::Teacher->value);
    $miStaff->givePermissionTo([Permission::QuranView->value, Permission::QuranManage->value]);
    StaffProfile::query()->create(['user_id' => $miStaff->id, 'unit_id' => $mi->id]);

    // Bab unit lain dan bab semua unit (unit_id null) ditolak.
    foreach ([$raChapter, $this->chapter] as $chapter) {
        $this->actingAs($miStaff)->put(route('admin.quran.pib.chapters.update', $chapter), ['name' => 'X'])->assertForbidden();
        $this->actingAs($miStaff)->delete(route('admin.quran.pib.chapters.destroy', $chapter))->assertForbidden();
    }
    $this->actingAs($miStaff)->put(route('admin.quran.pib.subchapters.update', $raSub), ['name' => 'X'])->assertForbidden();
    $this->actingAs($miStaff)->delete(route('admin.quran.pib.subchapters.destroy', $raSub))->assertForbidden();
    $this->actingAs($miStaff)->put(route('admin.quran.pib.materials.update', $raMaterial), ['name' => 'X', 'weight' => 1])->assertForbidden();
    $this->actingAs($miStaff)->delete(route('admin.quran.pib.materials.destroy', $raMaterial))->assertForbidden();

    expect($raChapter->refresh()->name)->toBe('Shalat')
        ->and(PibSubchapter::query()->whereKey($raSub->id)->exists())->toBeTrue()
        ->and(PibMaterial::query()->whereKey($raMaterial->id)->exists())->toBeTrue();

    // Bab unitnya sendiri boleh.
    $this->actingAs($miStaff)->delete(route('admin.quran.pib.chapters.destroy', $miChapter))->assertRedirect()->assertSessionHasNoErrors();
    expect(PibChapter::query()->whereKey($miChapter->id)->exists())->toBeFalse();
});
