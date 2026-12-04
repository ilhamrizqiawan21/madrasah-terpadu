<?php

declare(strict_types=1);

use App\Enums\ExamQuestionType;
use App\Enums\ExamResultStatus;
use App\Enums\ExamSessionStatus;
use App\Enums\ExamStatus;
use App\Enums\RemedialComponent;
use App\Enums\RemedialMethod;
use App\Enums\ReportTerm;
use App\Enums\Role;
use App\Exceptions\Cbt\ExamAccessException;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamResult;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Cbt\ExamSessionService;
use App\Services\ReportGrades\RemedialCbtService;
use App\Services\ReportGrades\RemedialService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
});

test('ujian CBT remedial hanya bisa dimasuki peserta student_ids, menyalin soal, pratinjau menandai sesi tak lengkap, dan tarik nilai idempoten', function (): void {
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
        'summary' => 'Statistika',
        'kktp' => 75,
        'include_in_mid' => true,
    ]);

    $stuRem1 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Peserta 1']);
    $stuRem2 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Peserta 2']);
    $stuOther = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Siswa Tuntas']);
    foreach ([$stuRem1, $stuRem2, $stuOther] as $s) {
        $s->enrollments()->create(['classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    }

    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $stuRem1->id, 'score' => '50.00']);
    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $stuRem2->id, 'score' => '55.00']);
    SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $stuOther->id, 'score' => '90.00']);

    // Ujian sumber dengan 1 soal
    $sourceExam = Exam::query()->create([
        'subject_id' => $subject->id,
        'title' => 'Ujian Utama Statistika',
        'grade' => (string) $classroom->grade,
        'classroom_ids' => [$classroom->id],
        'opens_at' => now()->subDays(2),
        'closes_at' => now()->subDay(),
        'duration_minutes' => 60,
        'shuffle_questions' => true,
        'shuffle_options' => true,
        'weights' => ['mcq' => 100, 'matching' => 0, 'essay_paper' => 0],
        'violation_limit' => 3,
        'device_modes' => ['browser'],
        'show_result_to_guardian' => false,
        'status' => ExamStatus::Finished,
        'created_by' => $teacher->id,
        'teacher_id' => $teacher->id,
    ]);
    ExamQuestion::query()->create([
        'exam_id' => $sourceExam->id,
        'type' => ExamQuestionType::Mcq,
        'body' => 'Berapa rata-rata dari 2 dan 4?',
        'is_rtl' => false,
        'sort_order' => 1,
    ]);

    $prog = app(RemedialService::class)->createProgram($assignment, [
        'term' => ReportTerm::Mid->value,
        'component' => RemedialComponent::Scope->value,
        'assessment_scope_id' => $scope->id,
        'method' => RemedialMethod::Cbt->value,
    ], $teacher);

    $cbt = app(RemedialCbtService::class);
    $exam = $cbt->createExamForProgram($prog, $sourceExam->id, $teacher);

    expect($exam->student_ids)->toEqualCanonicalizing([$stuRem1->id, $stuRem2->id])
        ->and($exam->questions()->count())->toBe(1)
        ->and($prog->fresh()->exam_id)->toBe($exam->id);

    // Buka ujian -> hanya peserta di student_ids yang bisa mulai sesi; teman sekelas (stuOther) ditolak!
    $exam->forceFill([
        'status' => ExamStatus::Running,
        'opens_at' => now()->subMinutes(10),
        'closes_at' => now()->addHour(),
    ])->save();

    $sessionService = app(ExamSessionService::class);
    expect(fn () => $sessionService->startOrResume($exam, $stuOther, 'browser', null))
        ->toThrow(ExamAccessException::class, 'peserta yang terdaftar');

    $session1 = $sessionService->startOrResume($exam, $stuRem1, 'browser', null);
    $session1->forceFill(['status' => ExamSessionStatus::Submitted])->save();
    ExamResult::query()->create([
        'exam_session_id' => $session1->id,
        'auto_points' => 88,
        'max_points' => 100,
        'score' => 88,
        'status' => ExamResultStatus::Final,
        'computed_at' => now(),
    ]);

    // Sebelum ditutup -> tarik nilai ditolak
    expect(fn () => $cbt->pullScores($prog->fresh(), $teacher))
        ->toThrow(ValidationException::class, 'ditutup');

    // Tutup ujian -> pratinjau menandai Peserta 2 belum lengkap, tarik nilai idempoten
    $exam->forceFill(['status' => ExamStatus::Finished])->save();
    $preview = $cbt->previewScores($prog->fresh(), $teacher);
    expect($preview['can_pull'])->toBeTrue()
        ->and($preview['incomplete_count'])->toBe(1);

    $pull1 = $cbt->pullScores($prog->fresh(), $teacher);
    $pull2 = $cbt->pullScores($prog->fresh(), $teacher);

    expect($pull1)->toBe(['pulled' => 1, 'incomplete' => 1])
        ->and($pull2)->toBe(['pulled' => 1, 'incomplete' => 1])
        ->and($prog->participants()->where('student_id', $stuRem1->id)->firstOrFail()->applied_score)->toBe('88.00')
        ->and($prog->participants()->where('student_id', $stuRem2->id)->firstOrFail()->applied_score)->toBeNull();
});
