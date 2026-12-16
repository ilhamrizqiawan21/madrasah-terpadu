<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\FeatureFlag;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Support\UsageGuard;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

// ADR-083 / T-2446: rombel dan mapel boleh dihapus bila belum dipakai.

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    FeatureFlag::query()->updateOrCreate(['key' => Feature::Cbt->value], ['enabled' => true]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->year = AcademicYear::factory()->create(['is_active' => true]);
});

it('deletes an unused classroom with an audit entry', function (): void {
    $classroom = Classroom::factory()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id]);

    $this->actingAs($this->admin)
        ->delete(route('admin.classrooms.destroy', $classroom))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(Classroom::query()->whereKey($classroom->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'deleted')->where('subject_id', $classroom->id)->exists())->toBeTrue();
});

it('refuses to delete a classroom with enrollments and keeps them', function (): void {
    $classroom = Classroom::factory()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id]);
    $enrollment = Enrollment::factory()->create(['classroom_id' => $classroom->id, 'academic_year_id' => $this->year->id]);

    $this->actingAs($this->admin)
        ->delete(route('admin.classrooms.destroy', $classroom))
        ->assertSessionHasErrors('classroom');

    expect(Classroom::query()->whereKey($classroom->id)->exists())->toBeTrue()
        ->and(Enrollment::query()->whereKey($enrollment->id)->exists())->toBeTrue();
});

it('refuses to delete a classroom targeted by a CBT exam', function (): void {
    $classroom = Classroom::factory()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id]);
    Exam::factory()->create(['classroom_ids' => [$classroom->id]]);

    $this->actingAs($this->admin)
        ->delete(route('admin.classrooms.destroy', $classroom))
        ->assertSessionHasErrors('classroom');

    expect(Classroom::query()->whereKey($classroom->id)->exists())->toBeTrue();
});

it('marks used classrooms on the page', function (): void {
    $used = Classroom::factory()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => '1-A']);
    $free = Classroom::factory()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => '1-B']);
    Enrollment::factory()->create(['classroom_id' => $used->id, 'academic_year_id' => $this->year->id]);

    $this->actingAs($this->admin)
        ->get(route('admin.classrooms.index', ['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has("deleteBlocked.{$used->id}")
            ->missing("deleteBlocked.{$free->id}"));
});

it('deletes an unused subject and refuses a subject with a teaching assignment', function (): void {
    $free = Subject::factory()->create(['unit_id' => $this->unit->id]);
    $used = Subject::factory()->create(['unit_id' => $this->unit->id]);
    $assignment = TeachingAssignment::factory()->create(['subject_id' => $used->id]);

    $this->actingAs($this->admin)
        ->delete(route('admin.cbt.subjects.destroy', $free))
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->admin)
        ->delete(route('admin.cbt.subjects.destroy', $used))
        ->assertSessionHasErrors('subject');

    expect(Subject::query()->whereKey($free->id)->exists())->toBeFalse()
        ->and(Subject::query()->whereKey($used->id)->exists())->toBeTrue()
        ->and(TeachingAssignment::query()->whereKey($assignment->id)->exists())->toBeTrue();
});

it('forbids deleting without permission or outside the bound unit', function (): void {
    $ra = Unit::factory()->create(['code' => 'RA']);
    $classroom = Classroom::factory()->create(['unit_id' => $ra->id, 'academic_year_id' => $this->year->id]);
    $subject = Subject::factory()->create(['unit_id' => $ra->id]);

    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);
    $this->actingAs($teacher)->delete(route('admin.classrooms.destroy', $classroom))->assertForbidden();
    $this->actingAs($teacher)->delete(route('admin.cbt.subjects.destroy', $subject))->assertForbidden();

    $miStaff = User::factory()->create();
    $miStaff->givePermissionTo([Permission::ClassroomsManage->value, Permission::CbtManage->value]);
    StaffProfile::query()->create(['user_id' => $miStaff->id, 'unit_id' => $this->unit->id]);
    $this->actingAs($miStaff)->delete(route('admin.classrooms.destroy', $classroom))->assertForbidden();
    $this->actingAs($miStaff)->delete(route('admin.cbt.subjects.destroy', $subject))->assertForbidden();

    expect(Classroom::query()->whereKey($classroom->id)->exists())->toBeTrue()
        ->and(Subject::query()->whereKey($subject->id)->exists())->toBeTrue();
});

it('lists every classroom_id and subject_id column in the usage guard', function (): void {
    // Kolom penaut yang sengaja bukan "pemakaian": konfigurasi yang boleh ikut terhapus.
    $ignored = ['audit_logs.subject_id', 'report_kktp_defaults.subject_id'];

    foreach (Schema::getTables() as $table) {
        $name = $table['name'];
        foreach (['classroom_id' => UsageGuard::CLASSROOM, 'subject_id' => UsageGuard::SUBJECT] as $column => $guard) {
            if (in_array("{$name}.{$column}", $ignored, true) || ! Schema::hasColumn($name, $column)) {
                continue;
            }

            expect(array_key_exists($name, $guard))->toBeTrue("Tabel {$name}.{$column} belum masuk UsageGuard (ADR-083).");
        }
    }
});
