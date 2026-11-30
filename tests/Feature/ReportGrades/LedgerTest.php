<?php

declare(strict_types=1);

use App\Enums\ReportTerm;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\LedgerService;
use Database\Seeders\RolesAndPermissionsSeeder;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * @return array{classroom: Classroom, homeroom: User}
 */
function ledgerSetup(): array
{
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $homeroom = User::factory()->create();
    $homeroom->assignRole(RoleEnum::Teacher->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '6-A', 'homeroom_teacher_id' => $homeroom->id]);

    $students = [];
    foreach (['Ahmad', 'Bilal', 'Citra', '=Dina'] as $name) {
        $student = Student::factory()->for($unit)->create(['name' => $name, 'status' => StudentStatus::Active]);
        Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
        $students[$name] = $student;
    }

    // Nilai rapor STS = (LM + STS) / 2; dibuat sama dengan nilai yang diinginkan.
    $scores = ['MTK' => ['Ahmad' => 90, 'Bilal' => 80, 'Citra' => 85, '=Dina' => null], 'IPA' => ['Ahmad' => 80, 'Bilal' => 90, 'Citra' => 60, '=Dina' => null]];
    foreach ($scores as $code => $byStudent) {
        $subject = Subject::factory()->create(['unit_id' => $unit->id, 'code' => $code, 'name' => $code === 'MTK' ? 'Matematika' : 'IPA']);
        $assignment = TeachingAssignment::factory()->create(['subject_id' => $subject->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
        $scope = AssessmentScope::query()->create(['teaching_assignment_id' => $assignment->id, 'sequence' => 1, 'summary' => 'x', 'kktp' => 70]);
        foreach ($byStudent as $name => $value) {
            SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $students[$name]->id, 'score' => $value]);
            TestScore::query()->create(['teaching_assignment_id' => $assignment->id, 'student_id' => $students[$name]->id, 'term' => 'mid', 'score' => $value]);
        }
    }

    return compact('classroom', 'homeroom');
}

test('leger menghitung jumlah, rerata, peringkat dengan nilai seri berbagi peringkat, dan rerata kelas per mapel', function (): void {
    ['classroom' => $classroom] = ledgerSetup();

    $ledger = app(LedgerService::class)->build($classroom, ReportTerm::Mid);
    $byName = collect($ledger['rows'])->keyBy('name');

    expect(array_column($ledger['subjects'], 'code'))->toBe(['IPA', 'MTK'])
        ->and($byName['Ahmad']['total'])->toBe(170)
        ->and($byName['Ahmad']['average'])->toBe('85,0')
        ->and($byName['Ahmad']['rank'])->toBe(1)
        ->and($byName['Bilal']['rank'])->toBe(1)
        ->and($byName['Citra']['rank'])->toBe(3)
        ->and($byName['Citra']['below'])->toBe([true, false])
        ->and($byName['=Dina']['rank'])->toBeNull()
        ->and($ledger['subjects'][0]['average'])->toBe('76,7');
});

test('wali kelas mengunduh leger PDF dan Excel, Excel menetralkan rumus, dan guru lain ditolak', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom] = ledgerSetup();
    $stranger = User::factory()->create();
    $stranger->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($homeroom)->get(route('admin.report-classes.ledger', ['classroom' => $classroom, 'term' => 'mid', 'format' => 'pdf']))
        ->assertOk()->assertHeader('content-type', 'application/pdf');

    $excel = $this->actingAs($homeroom)->get(route('admin.report-classes.ledger', ['classroom' => $classroom, 'term' => 'mid', 'format' => 'excel']))
        ->assertOk()->assertDownload('Leger_STS_6-A.xlsx');

    $reader = new Reader;
    $reader->open($excel->getFile()->getPathname());
    $names = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $names[] = $row->toArray()[2] ?? null;
        }
    }
    $reader->close();
    expect($names)->toContain("'=Dina")->not->toContain('=Dina');

    $this->actingAs($stranger)->get(route('admin.report-classes.ledger', ['classroom' => $classroom, 'term' => 'mid', 'format' => 'pdf']))
        ->assertForbidden();
});
