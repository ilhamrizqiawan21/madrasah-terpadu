<?php

declare(strict_types=1);

use App\Enums\RemedialComponent;
use App\Enums\RemedialMethod;
use App\Enums\RemedialParticipantStatus;
use App\Enums\RemedialProgramStatus;
use App\Enums\ReportTerm;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\GradeSubmission;
use App\Models\RemedialProgram;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('guru hanya melihat penugasannya sendiri, bisa buat -> nilai -> selesai, dan galat terkirim tampil', function (): void {
    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->create(['is_active' => true]);
    $classroom = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id]);
    $subject = Subject::factory()->create(['unit_id' => $unit->id]);

    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);

    $otherTeacher = User::factory()->create();
    $otherTeacher->assignRole(Role::Teacher->value);

    $assignment = TeachingAssignment::query()->create([
        'academic_year_id' => $year->id,
        'classroom_id' => $classroom->id,
        'subject_id' => $subject->id,
        'user_id' => $teacher->id,
    ]);

    $scope = AssessmentScope::query()->create([
        'teaching_assignment_id' => $assignment->id,
        'sequence' => 1,
        'summary' => 'Aljabar Dasar',
        'kktp' => 75,
        'include_in_mid' => true,
    ]);

    $student = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Zaid']);
    $student->enrollments()->create(['classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $student->id, 'score' => '55.00']);

    // Guru lain tidak melihat saran atau penugasan ini
    $this->actingAs($otherTeacher)
        ->get(route('admin.remedial.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/remedial/index')
            ->has('assignments', 0)
            ->has('suggestions', 0)
        );

    // Guru pemilik melihat saran Perlu remedial
    $this->actingAs($teacher)
        ->get(route('admin.remedial.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/remedial/index')
            ->has('assignments', 1)
            ->has('suggestions', 1)
            ->where('suggestions.0.below_count', 1)
        );

    // Buat program
    $this->actingAs($teacher)
        ->post(route('admin.remedial.store'), [
            'teaching_assignment_id' => $assignment->id,
            'term' => ReportTerm::Mid->value,
            'component' => RemedialComponent::Scope->value,
            'assessment_scope_id' => $scope->id,
            'method' => RemedialMethod::WrittenTest->value,
            'scheduled_on' => '2027-02-12',
        ])
        ->assertRedirect();

    $program = RemedialProgram::query()->firstOrFail();

    // Guru lain tidak bisa membuka layar nilai program ini
    $this->actingAs($otherTeacher)
        ->get(route('admin.remedial.show', $program))
        ->assertForbidden();

    // Input nilai -> selesai
    $participant = $program->participants()->firstOrFail();
    $this->actingAs($teacher)
        ->post(route('admin.remedial.scores', $program), [
            'entries' => [
                ['participant_id' => $participant->id, 'status' => RemedialParticipantStatus::Scored->value, 'remedial_score' => 86],
            ],
        ])
        ->assertRedirect();

    expect($program->fresh()->status)->toBe(RemedialProgramStatus::Completed)
        ->and($participant->fresh()->applied_score)->toBe('86.00');

    // Setelah terkirim -> simpan nilai gagal dengan error pada key 'term'
    GradeSubmission::query()->create([
        'teaching_assignment_id' => $assignment->id,
        'term' => ReportTerm::Mid->value,
        'submitted_by' => $teacher->id,
        'submitted_at' => now(),
    ]);

    $this->actingAs($teacher)
        ->post(route('admin.remedial.scores', $program), [
            'entries' => [
                ['participant_id' => $participant->id, 'status' => RemedialParticipantStatus::Scored->value, 'remedial_score' => 90],
            ],
        ])
        ->assertSessionHasErrors('term');
});
