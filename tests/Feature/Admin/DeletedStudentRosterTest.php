<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('siswa terhapus tidak ikut daftar rombel dan halaman yang memakai daftar rombel tidak error (ADR-042)', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $homeroom = User::factory()->create();
    $homeroom->assignRole(RoleEnum::Teacher->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['homeroom_teacher_id' => $homeroom->id]);
    $students = Student::factory()->for($unit)->count(2)->create(['status' => StudentStatus::Active]);
    foreach ($students as $student) {
        Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    }
    $students[0]->delete();

    expect(Enrollment::query()->where('classroom_id', $classroom->id)->count())->toBe(1)
        ->and(Enrollment::query()->withoutGlobalScope(Enrollment::SCOPE_EXISTING_STUDENT)->where('classroom_id', $classroom->id)->count())->toBe(2);

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    foreach (['admin.behavior.index', 'admin.behavior.achievements.index', 'admin.quran.index', 'admin.quran.pib.index', 'admin.habits.verify.index', 'admin.students.promotion-decisions.index'] as $route) {
        $this->actingAs($admin)->get(route($route, ['classroom_id' => $classroom->id]))->assertSuccessful();
    }

    $students[0]->restore();
    expect(Enrollment::query()->where('classroom_id', $classroom->id)->count())->toBe(2);
});
