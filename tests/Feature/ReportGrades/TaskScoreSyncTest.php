<?php

declare(strict_types=1);

use App\Enums\ReportTerm;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\GradeEntryService;
use App\Services\ReportGrades\GradeSheetBuilder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * @return array{teacher: User, subject: Subject, classroom: Classroom, teaching: TeachingAssignment, students: list<Student>}
 */
function taskSetup(bool $withTeaching = true): array
{
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '5-A', 'grade' => '5', 'homeroom_teacher_id' => $teacher->id]);
    $subject = Subject::factory()->create(['unit_id' => $unit->id, 'name' => 'IPAS']);
    $teaching = TeachingAssignment::factory()->create([
        'user_id' => $teacher->id, 'subject_id' => $subject->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id,
    ]);
    if (! $withTeaching) {
        $teaching->delete();
    }
    $students = [];
    foreach (['Siswa Satu', 'Siswa Dua', 'Siswa Tiga'] as $name) {
        $student = Student::factory()->for($unit)->create(['name' => $name, 'status' => StudentStatus::Active]);
        Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
        $students[] = $student;
    }

    return compact('teacher', 'subject', 'classroom', 'teaching', 'students');
}

function taskCreate(array $s, bool $count = true, string $title = 'PR Ekosistem'): Assignment
{
    return Assignment::query()->create([
        'subject_id' => $s['subject']->id, 'classroom_id' => $s['classroom']->id, 'teacher_id' => $s['teacher']->id,
        'title' => $title, 'due_at' => now()->addDay(), 'count_in_report' => $count,
    ]);
}

function taskGrade(User $teacher, Assignment $assignment, Student $student, int $score)
{
    return test()->actingAs($teacher)->put(route('admin.assignments.grade', [$assignment, $student]), ['score' => $score]);
}

test('nilai tugas yang dihitung membentuk SUM sendiri dan ikut berubah saat dinilai ulang; yang belum dinilai tetap kosong', function (): void {
    $s = taskSetup();
    $task = taskCreate($s);

    // Belum ada nilai: belum ada SUM.
    expect(AssessmentScope::query()->count())->toBe(0);

    taskGrade($s['teacher'], $task, $s['students'][0], 80)->assertSessionHasNoErrors();
    $scope = AssessmentScope::query()->firstOrFail();
    expect($scope->summary)->toBe('PR Ekosistem')
        ->and($scope->include_in_mid)->toBeTrue()
        ->and($task->refresh()->report_scope_id)->toBe($scope->id)
        ->and(SummativeScore::query()->where('assessment_scope_id', $scope->id)->count())->toBe(1);

    taskGrade($s['teacher'], $task, $s['students'][0], 90);
    taskGrade($s['teacher'], $task, $s['students'][1], 70);
    $scores = SummativeScore::query()->where('assessment_scope_id', $scope->id)->pluck('score', 'student_id');
    expect(AssessmentScope::query()->count())->toBe(1)
        ->and($scores)->toHaveCount(2)
        ->and($scores[$s['students'][0]->id])->toBe('90.00')
        ->and($scores[$s['students'][1]->id])->toBe('70.00')
        ->and($scores->has($s['students'][2]->id))->toBeFalse();
});

test('tugas lama dan tugas yang tidak dihitung tidak mengubah rapor; menyalakannya menyalin nilai yang sudah ada', function (): void {
    $s = taskSetup();
    $task = taskCreate($s, false);
    taskGrade($s['teacher'], $task, $s['students'][0], 85);
    expect(AssessmentScope::query()->count())->toBe(0);

    $this->actingAs($s['teacher'])->put(route('admin.assignments.update', $task), [
        'subject_id' => $s['subject']->id, 'classroom_id' => $s['classroom']->id, 'title' => 'PR Ekosistem',
        'due_date' => '2026-12-20', 'due_time' => '20:00', 'count_in_report' => 1,
    ])->assertSessionHasNoErrors();

    $scope = AssessmentScope::query()->firstOrFail();
    expect(SummativeScore::query()->where('assessment_scope_id', $scope->id)->value('score'))->toBe('85.00');
});

test('SUM dari tugas dan SUM manual dirata-rata bersama, dan SUM dari tugas tidak bisa diubah manual', function (): void {
    $s = taskSetup();
    $task = taskCreate($s);
    $student = $s['students'][0];
    taskGrade($s['teacher'], $task, $student, 80);

    $manual = AssessmentScope::query()->create(['teaching_assignment_id' => $s['teaching']->id, 'sequence' => 2, 'summary' => 'Ulangan harian', 'kktp' => 70, 'include_in_mid' => true]);
    SummativeScore::query()->create(['assessment_scope_id' => $manual->id, 'student_id' => $student->id, 'score' => 100]);

    $sheet = app(GradeSheetBuilder::class)->build($s['teaching'], ReportTerm::Final);
    $row = collect($sheet['students'])->firstWhere('student_id', $student->id);
    expect((float) $row['average'])->toBe(90.0)
        ->and(collect($sheet['scopes'])->firstWhere('sequence', 1)['source_assignment']['title'])->toBe('PR Ekosistem');

    $fromTask = AssessmentScope::query()->where('sequence', 1)->firstOrFail();
    expect(fn () => app(GradeEntryService::class)->saveScores($s['teacher'], $s['teaching'], ReportTerm::Mid, [
        ['student_id' => $student->id, 'scores' => [$fromTask->id => 10]],
    ]))->toThrow(ValidationException::class);
    expect(SummativeScore::query()->where('assessment_scope_id', $fromTask->id)->value('score'))->toBe('80.00');
});

test('mematikan hitungan menghapus SUM dari tugas dan merapatkan nomor; SUM manual tetap', function (): void {
    $s = taskSetup();
    $task = taskCreate($s);
    taskGrade($s['teacher'], $task, $s['students'][0], 80);
    $manual = AssessmentScope::query()->create(['teaching_assignment_id' => $s['teaching']->id, 'sequence' => 2, 'summary' => 'Ulangan harian', 'kktp' => 70, 'include_in_mid' => true]);

    $this->actingAs($s['teacher'])->put(route('admin.assignments.update', $task), [
        'subject_id' => $s['subject']->id, 'classroom_id' => $s['classroom']->id, 'title' => 'PR Ekosistem',
        'due_date' => '2026-12-20', 'due_time' => '20:00', 'count_in_report' => 0,
    ])->assertSessionHasNoErrors();

    expect(AssessmentScope::query()->count())->toBe(1)
        ->and($manual->refresh()->sequence)->toBe(1)
        ->and($task->refresh()->count_in_report)->toBeFalse()
        ->and($task->report_scope_id)->toBeNull();
});

test('nilai rapor yang sudah dikirim tidak berubah oleh nilai tugas dan guru diberi peringatan', function (): void {
    $s = taskSetup();
    $task = taskCreate($s);
    taskGrade($s['teacher'], $task, $s['students'][0], 80);
    GradeSubmission::query()->create(['teaching_assignment_id' => $s['teaching']->id, 'term' => 'final', 'submitted_by' => $s['teacher']->id, 'submitted_at' => now()]);

    taskGrade($s['teacher'], $task, $s['students'][0], 50)->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'warning');
    expect(SummativeScore::query()->where('student_id', $s['students'][0]->id)->value('score'))->toBe('80.00');
});

test('mapel tanpa penugasan mengajar: nilai tugas tersimpan, rapor tidak berubah, guru diberi peringatan', function (): void {
    $s = taskSetup(false);
    $task = taskCreate($s);

    taskGrade($s['teacher'], $task, $s['students'][0], 80)->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'warning');
    expect(AssessmentScope::query()->count())->toBe(0)
        ->and($task->submissions()->value('score'))->toBe(80);
});
