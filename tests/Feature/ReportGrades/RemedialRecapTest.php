<?php

declare(strict_types=1);

use App\Enums\RemedialComponent;
use App\Enums\RemedialMethod;
use App\Enums\RemedialParticipantStatus;
use App\Enums\ReportTerm;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\RemedialService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('wali kelas hanya melihat rombel perwaliannya dan pemantau melihat rekap sesuai unit serta ekspor PDF/Excel', function (): void {
    $unitA = Unit::factory()->create();
    $unitB = Unit::factory()->create();
    $year = AcademicYear::factory()->create(['is_active' => true]);

    $homeroomA = User::factory()->create();
    $homeroomA->assignRole(Role::Teacher->value);
    $homeroomB = User::factory()->create();
    $homeroomB->assignRole(Role::Teacher->value);

    $headA = User::factory()->create();
    $headA->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $headA->id, 'unit_id' => $unitA->id]);

    $classA = Classroom::factory()->create(['unit_id' => $unitA->id, 'academic_year_id' => $year->id, 'homeroom_teacher_id' => $homeroomA->id]);
    $classB = Classroom::factory()->create(['unit_id' => $unitB->id, 'academic_year_id' => $year->id, 'homeroom_teacher_id' => $homeroomB->id]);
    $subject = Subject::factory()->create(['unit_id' => $unitA->id]);

    $assignment = TeachingAssignment::query()->create([
        'academic_year_id' => $year->id,
        'classroom_id' => $classA->id,
        'subject_id' => $subject->id,
        'user_id' => $homeroomA->id,
    ]);
    $scope = AssessmentScope::query()->create([
        'teaching_assignment_id' => $assignment->id,
        'sequence' => 1,
        'summary' => 'Materi 1',
        'kktp' => 75,
        'include_in_mid' => true,
    ]);

    $stu = Student::factory()->create(['unit_id' => $unitA->id, 'name' => 'Salman']);
    $stu->enrollments()->create(['classroom_id' => $classA->id, 'academic_year_id' => $year->id]);
    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $stu->id, 'score' => '55.00']);

    $service = app(RemedialService::class);
    $prog = $service->createProgram($assignment, [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $scope->id,
        'method' => RemedialMethod::Assignment->value,
    ], $homeroomA);

    // Wali kelas A melihat rombel A dengan 1 peserta belum dinilai
    $this->actingAs($homeroomA)
        ->get(route('admin.remedial.classroom', ['classroom_id' => $classA->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/remedial/classroom')
            ->where('unscoredCount', 1)
            ->has('rows', 1)
        );

    // Wali kelas B ditolak membuka rombel A (IDOR)
    $this->actingAs($homeroomB)
        ->get(route('admin.remedial.classroom', ['classroom_id' => $classA->id]))
        ->assertForbidden();

    // Nilai peserta -> tuntas
    $service->scoreParticipants($prog, [
        ['participant_id' => $prog->participants[0]->id, 'status' => RemedialParticipantStatus::Scored->value, 'remedial_score' => 82],
    ], $homeroomA);

    // Kepala unit A melihat rekap unit A (1 peserta, 1 tuntas) dan ditolak unit B
    $this->actingAs($headA)
        ->get(route('admin.remedial.recap', ['unit_id' => $unitB->id]))
        ->assertForbidden();

    $this->actingAs($headA)
        ->get(route('admin.remedial.recap'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/remedial/recap')
            ->where('summary.participants', 1)
            ->where('summary.passed', 1)
            ->where('summary.not_passed', 0)
        );

    // Ekspor PDF & Excel berhasil
    $this->actingAs($headA)
        ->get(route('admin.remedial.recap', ['export' => 'pdf']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($headA)
        ->get(route('admin.remedial.recap', ['export' => 'excel']))
        ->assertOk();
});
