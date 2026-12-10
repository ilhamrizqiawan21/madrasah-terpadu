<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\ReportTerm;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Classroom;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Nilai tugas e-learning menjadi sumatif rapor (ADR-081). Tugas yang ditandai `count_in_report`
 * punya satu lingkup materi (SUM) sendiri pada penugasan mengajar mapel + rombelnya; nilai yang
 * dinilai guru disalin ke SUM itu. Nilai kosong tetap kosong (bukan 0). Lingkup manual dan lingkup
 * dari tugas hidup berdampingan, semuanya dirata-rata oleh rumus rapor yang sudah ada.
 */
final class TaskScoreSyncService
{
    public const string SYNCED = 'synced';

    public const string REMOVED = 'removed';

    public const string OFF = 'off';

    public const string NO_TEACHING_ASSIGNMENT = 'no_teaching_assignment';

    public const string LOCKED = 'locked';

    public function __construct(
        private readonly GradeEntryService $entries,
        private readonly GradeSheetBuilder $sheets,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Samakan SUM rapor dengan tugas: buat/perbarui dan salin nilai bila dihitung, lepas bila tidak.
     *
     * @return self::SYNCED|self::REMOVED|self::OFF|self::NO_TEACHING_ASSIGNMENT|self::LOCKED
     */
    public function reconcile(Assignment $assignment): string
    {
        return $assignment->count_in_report ? $this->sync($assignment) : $this->unlink($assignment);
    }

    /** @return self::SYNCED|self::NO_TEACHING_ASSIGNMENT|self::LOCKED */
    private function sync(Assignment $assignment): string
    {
        $teaching = $this->teachingAssignment($assignment);
        if ($teaching === null) {
            return self::NO_TEACHING_ASSIGNMENT;
        }
        $submitted = $this->entries->submittedTerms($teaching);
        $scope = $assignment->reportScope;
        if (in_array(ReportTerm::Final, $submitted, true)
            || ($scope !== null && $scope->include_in_mid && in_array(ReportTerm::Mid, $submitted, true))) {
            return self::LOCKED;
        }
        $teacher = $assignment->teacher()->firstOrFail();

        $roster = $this->sheets->students($teaching)->pluck('id')->all();
        $graded = AssignmentSubmission::query()->where('assignment_id', $assignment->id)->whereNotNull('score')->whereIn('student_id', $roster)->get(['student_id', 'score']);
        if ($scope === null && $graded->isEmpty()) {
            // SUM dibuat saat nilai pertama masuk, supaya tugas yang belum dinilai tidak menambah SUM kosong.
            return self::SYNCED;
        }

        return DB::transaction(function () use ($assignment, $teaching, $submitted, $scope, $teacher, $graded): string {
            $summary = mb_substr($assignment->title, 0, 500);
            if ($scope === null) {
                $scope = $this->entries->addScope($teacher, $teaching, [
                    'summary' => $summary,
                    'kktp' => $this->sheets->config($teaching)['kktp'],
                    'include_in_mid' => ! in_array(ReportTerm::Mid, $submitted, true),
                    'learning_objective_id' => null,
                ]);
                $assignment->forceFill(['report_scope_id' => $scope->id])->save();
            } elseif ($scope->summary !== $summary) {
                $this->entries->updateScope($teacher, $scope, [
                    'summary' => $summary, 'kktp' => $scope->kktp, 'include_in_mid' => $scope->include_in_mid,
                    'learning_objective_id' => $scope->learning_objective_id,
                ]);
            }

            $existing = SummativeScore::query()->where('assessment_scope_id', $scope->id)->pluck('score', 'student_id');
            $now = now();
            $rows = [];
            foreach ($graded as $submission) {
                $value = number_format((float) $submission->score, 2, '.', '');
                $current = $existing->get($submission->student_id);
                if ($current !== null && number_format((float) $current, 2, '.', '') === $value) {
                    continue;
                }
                $rows[] = ['assessment_scope_id' => $scope->id, 'student_id' => $submission->student_id, 'score' => $value, 'created_at' => $now, 'updated_at' => $now];
            }
            if ($rows !== []) {
                SummativeScore::query()->upsert($rows, ['assessment_scope_id', 'student_id'], ['score', 'updated_at']);
                $this->audit->record('grades.task_synced', $teaching, null, [
                    'assignment_id' => $assignment->id, 'scope_id' => $scope->id, 'cells' => count($rows),
                ], $teacher->id);
            }

            return self::SYNCED;
        });
    }

    /**
     * Tugas tidak lagi dihitung: SUM-nya dihapus bila belum terkirim; bila sudah terkirim, SUM tetap
     * ada sebagai lingkup biasa (hanya tautannya dilepas).
     *
     * @return self::REMOVED|self::OFF|self::LOCKED
     */
    private function unlink(Assignment $assignment): string
    {
        $scope = $assignment->reportScope;
        if ($scope === null) {
            return self::OFF;
        }
        $teaching = $scope->teachingAssignment()->firstOrFail();
        $submitted = $this->entries->submittedTerms($teaching);
        if (in_array(ReportTerm::Final, $submitted, true) || ($scope->include_in_mid && in_array(ReportTerm::Mid, $submitted, true))) {
            $assignment->forceFill(['report_scope_id' => null])->save();

            return self::LOCKED;
        }
        $this->entries->deleteScope($assignment->teacher()->firstOrFail(), $scope);
        $assignment->refresh();

        return self::REMOVED;
    }

    private function teachingAssignment(Assignment $assignment): ?TeachingAssignment
    {
        $classroom = Classroom::query()->find($assignment->classroom_id);
        if ($classroom === null) {
            return null;
        }

        return TeachingAssignment::query()
            ->where('classroom_id', $classroom->id)
            ->where('academic_year_id', $classroom->academic_year_id)
            ->where('subject_id', $assignment->subject_id)
            ->orderBy('id')
            ->first();
    }
}
