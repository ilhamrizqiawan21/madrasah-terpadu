<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\ExamResultStatus;
use App\Enums\ReportTerm;
use App\Models\Enrollment;
use App\Models\ExamResult;
use App\Models\GradeSubmission;
use App\Models\ReportLock;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Services\Audit\AuditLogger;

final class CbtReportScoreService
{
    public function sync(ExamResult $result): void
    {
        $session = $result->session()->with('exam')->firstOrFail();
        $exam = $session->exam;
        $term = ReportTerm::tryFrom((string) $exam->getAttribute('report_term'));
        if ($term === null || $result->status !== ExamResultStatus::Final || $result->score === null || $exam->student_ids !== null) {
            return;
        }

        $enrollment = Enrollment::query()->where('student_id', $session->student_id)
            ->whereIn('classroom_id', $exam->classroom_ids ?? [])
            ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))->first();
        if ($enrollment === null) {
            return;
        }
        $assignment = TeachingAssignment::query()->where('classroom_id', $enrollment->classroom_id)
            ->where('academic_year_id', $enrollment->academic_year_id)
            ->where('subject_id', $exam->subject_id)->lockForUpdate()->first();
        if ($assignment === null
            || GradeSubmission::query()->where('teaching_assignment_id', $assignment->id)->where('term', $term->value)->exists()
            || ReportLock::query()->where('classroom_id', $assignment->classroom_id)->where('term', $term->value)->exists()) {
            return;
        }
        $score = TestScore::query()->firstOrNew([
            'teaching_assignment_id' => $assignment->id,
            'student_id' => $session->student_id,
            'term' => $term->value,
        ]);
        $before = $score->score;
        $score->score = (string) max((float) ($score->score ?? 0), $result->score);
        $score->save();
        if ($score->wasRecentlyCreated || $score->wasChanged('score')) {
            app(AuditLogger::class)->record(
                'report.cbt_score_synced', $score, ['score' => $before],
                ['score' => $score->score, 'exam_id' => $exam->id], $exam->created_by,
            );
        }
    }
}
