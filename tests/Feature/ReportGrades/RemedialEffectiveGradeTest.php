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
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\GradeSheetBuilder;
use App\Services\ReportGrades\RdmTemplateExport;
use App\Services\ReportGrades\RemedialService;
use Database\Seeders\RolesAndPermissionsSeeder;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('GradeSheetBuilder memakai nilai efektif terbesar dari percobaan remedial, menjaga nilai asli, dan ekspor RDM memuat nilai efektif', function (): void {
    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->create(['is_active' => true]);
    $classroom = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id]);
    $subject = Subject::factory()->create(['unit_id' => $unit->id]);
    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);

    $assignment = TeachingAssignment::query()->create([
        'academic_year_id' => $year->id,
        'classroom_id' => $classroom->id,
        'subject_id' => $subject->id,
        'user_id' => $teacher->id,
    ]);

    $scope = AssessmentScope::query()->create([
        'teaching_assignment_id' => $assignment->id,
        'sequence' => 1,
        'summary' => 'Pecahan',
        'kktp' => 75,
        'include_in_mid' => true,
    ]);

    $stuA = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Ahmad']);
    $stuB = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Budi']);
    $stuA->enrollments()->create(['classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    $stuB->enrollments()->create(['classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);

    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $stuA->id, 'score' => '50.00']);
    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $stuB->id, 'score' => '80.00']);
    TestScore::query()->create(['teaching_assignment_id' => $assignment->id, 'student_id' => $stuA->id, 'term' => ReportTerm::Mid, 'score' => '80.00']);
    TestScore::query()->create(['teaching_assignment_id' => $assignment->id, 'student_id' => $stuB->id, 'term' => ReportTerm::Mid, 'score' => '80.00']);

    $builder = app(GradeSheetBuilder::class);

    // Sebelum remedial: Ahmad sumatif 50, tes 80 -> rapor 65 (belum tercapai)
    $before = $builder->build($assignment, ReportTerm::Mid);
    $rowABefore = collect($before['students'])->firstWhere('student_id', $stuA->id);
    $rowBBefore = collect($before['students'])->firstWhere('student_id', $stuB->id);
    expect($rowABefore['report_score'])->toBe(65)
        ->and($rowBBefore['report_score'])->toBe(80);

    // Percobaan 1: nilai 84; Percobaan 2: nilai 72 -> nilai efektif = TERBESAR = 84.00
    $service = app(RemedialService::class);
    $p1 = $service->createProgram($assignment, [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $scope->id,
        'method' => RemedialMethod::WrittenTest->value,
    ], $teacher);
    $service->scoreParticipants($p1, [
        ['participant_id' => $p1->participants[0]->id, 'status' => RemedialParticipantStatus::Scored->value, 'remedial_score' => 84],
    ], $teacher);

    $p2 = $service->createProgram($assignment, [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $scope->id,
        'method' => RemedialMethod::OralTest->value,
        'student_ids' => [$stuA->id],
    ], $teacher);
    $service->scoreParticipants($p2, [
        ['participant_id' => $p2->participants[0]->id, 'status' => RemedialParticipantStatus::Scored->value, 'remedial_score' => 72],
    ], $teacher);

    $after = $builder->build($assignment, ReportTerm::Mid);
    $rowAAfter = collect($after['students'])->firstWhere('student_id', $stuA->id);
    $rowBAfter = collect($after['students'])->firstWhere('student_id', $stuB->id);

    // Nilai rapor Ahmad = (84 + 80) / 2 = 82; Budi tetap 80; nilai asli di DB tetap 50.00
    expect($rowAAfter['scores'][$scope->id])->toBe('84.00')
        ->and($rowAAfter['remedial_originals']['scopes'][$scope->id])->toBe('50.00')
        ->and($rowAAfter['report_score'])->toBe(82)
        ->and($rowBAfter['report_score'])->toBe(80)
        ->and(SummativeScore::query()->where('assessment_scope_id', $scope->id)->where('student_id', $stuA->id)->value('score'))->toBe('50.00');

    // Ekspor RDM memuat nilai efektif (84)
    $path = app(RdmTemplateExport::class)->summative($assignment);
    $reader = new Reader;
    $reader->open($path);
    $values = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $values[] = $row->toArray();
        }
        break;
    }
    $reader->close();
    @unlink($path);

    // Baris 7 (index 6) = Ahmad, nilai efektif 84 muncul di baris Ahmad
    $ahmadRow = collect($values)->first(static fn (array $r): bool => in_array('Ahmad', $r, true));
    expect($ahmadRow)->not->toBeNull()
        ->and(in_array(84, $ahmadRow, true) || in_array(84.0, $ahmadRow, true) || in_array('84', $ahmadRow, true))->toBeTrue();
});
