<?php

declare(strict_types=1);

use App\Enums\ExamResultStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamSession;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\CbtReportScoreService;
use Illuminate\Support\Facades\DB;

test('hasil CBT final masuk nilai tes dan hasil menunggu essay belum masuk', function (): void {
    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->active()->create();
    $room = Classroom::factory()->for($unit)->for($year)->create();
    $subject = Subject::factory()->for($unit)->create();
    $teacher = User::factory()->create();
    $assignment = TeachingAssignment::factory()->create([
        'user_id' => $teacher->id, 'subject_id' => $subject->id,
        'classroom_id' => $room->id, 'academic_year_id' => $year->id,
    ]);
    $student = Student::factory()->for($unit)->create();
    Enrollment::query()->create(['student_id' => $student->id, 'classroom_id' => $room->id, 'academic_year_id' => $year->id]);
    $exam = Exam::factory()->create(['subject_id' => $subject->id, 'classroom_ids' => [$room->id], 'report_term' => 'mid']);
    $session = ExamSession::factory()->create(['exam_id' => $exam->id, 'student_id' => $student->id]);
    $result = ExamResult::query()->create([
        'exam_session_id' => $session->id, 'auto_points' => 60, 'essay_points' => null,
        'max_points' => 100, 'score' => 60, 'status' => ExamResultStatus::AwaitingEssay, 'computed_at' => now(),
    ]);
    $service = app(CbtReportScoreService::class);
    DB::transaction(fn () => $service->sync($result));
    expect(TestScore::count())->toBe(0);
    $result->update(['status' => ExamResultStatus::Final]);
    DB::transaction(fn () => $service->sync($result));
    $this->assertDatabaseHas('test_scores', ['teaching_assignment_id' => $assignment->id, 'student_id' => $student->id, 'term' => 'mid', 'score' => 60]);
    DB::transaction(fn () => $service->sync($result));
    expect(TestScore::count())->toBe(1);
});
