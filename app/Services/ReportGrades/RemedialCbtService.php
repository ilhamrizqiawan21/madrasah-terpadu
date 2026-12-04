<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\ExamResultStatus;
use App\Enums\ExamStatus;
use App\Enums\Permission;
use App\Enums\RemedialMethod;
use App\Enums\RemedialParticipantStatus;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamQuestionOption;
use App\Models\ExamSession;
use App\Models\RemedialProgram;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Integrasi CBT remedial tahap 2 (ADR-051 butir 5 / T-2106):
 * buat ujian CBT khusus peserta remedial (`exams.student_ids`), pratinjau hasil, dan tarik nilai idempoten.
 */
final class RemedialCbtService
{
    public function __construct(
        private readonly RemedialService $remedial,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Membuat ujian CBT remedial khusus untuk peserta aktif program (`exams.student_ids`),
     * opsional menyalin soal dari ujian sumber.
     *
     * @throws AuthorizationException
     */
    public function createExamForProgram(RemedialProgram $program, ?int $sourceExamId, User $actor): Exam
    {
        $program->loadMissing([
            'teachingAssignment.classroom',
            'teachingAssignment.subject',
            'assessmentScope',
            'participants',
        ]);
        $assignment = $program->teachingAssignment;
        $this->authorize($program, $actor);

        if ($program->method !== RemedialMethod::Cbt) {
            throw ValidationException::withMessages(['exam' => 'Ujian CBT hanya dapat dibuat untuk program remedial bermetode CBT.']);
        }
        if ($program->exam_id !== null) {
            throw ValidationException::withMessages(['exam' => 'Program remedial ini sudah memiliki ujian CBT.']);
        }

        $studentIds = array_values(
            $program->participants
                ->where('status', '!=', RemedialParticipantStatus::Excluded)
                ->pluck('student_id')
                ->map(intval(...))
                ->unique()
                ->all(),
        );

        if ($studentIds === []) {
            throw ValidationException::withMessages(['exam' => 'Tidak ada peserta aktif untuk ujian CBT remedial.']);
        }

        $sourceExam = null;
        if ($sourceExamId !== null) {
            $sourceExam = Exam::query()->with('questions.options')->whereKey($sourceExamId)->first();
            if ($sourceExam === null || $sourceExam->subject_id !== $assignment->subject_id) {
                throw ValidationException::withMessages(['source_exam_id' => 'Ujian sumber tidak ditemukan atau berbeda mata pelajaran.']);
            }
        }

        return DB::transaction(function () use ($program, $assignment, $studentIds, $sourceExam, $actor): Exam {
            $now = CarbonImmutable::now(AppTimezone::name());
            $opensAt = $program->scheduled_on !== null
                ? $program->scheduled_on->setTime(7, 30)
                : $now->addDay()->setTime(7, 30);

            $compTitle = $program->assessmentScope !== null
                ? "LM {$program->assessmentScope->sequence}"
                : $program->component->label();

            $exam = Exam::query()->create([
                'exam_period_id' => $sourceExam?->exam_period_id,
                'subject_id' => $assignment->subject_id,
                'title' => mb_substr("Remedial {$assignment->subject->name} · {$compTitle} ({$assignment->classroom->name})", 0, 150),
                'grade' => (string) $assignment->classroom->grade,
                'classroom_ids' => [$assignment->classroom_id],
                'student_ids' => $studentIds,
                'opens_at' => $opensAt,
                'closes_at' => $opensAt->addHours(2),
                'duration_minutes' => $sourceExam !== null ? $sourceExam->duration_minutes : 45,
                'shuffle_questions' => $sourceExam !== null ? $sourceExam->shuffle_questions : true,
                'shuffle_options' => $sourceExam !== null ? $sourceExam->shuffle_options : true,
                'weights' => $sourceExam !== null ? $sourceExam->weights : ['mcq' => 100, 'matching' => 0, 'essay_paper' => 0],
                'access_token' => null,
                'violation_limit' => $sourceExam !== null ? $sourceExam->violation_limit : 3,
                'device_modes' => $sourceExam !== null ? $sourceExam->device_modes : ['browser'],
                'show_result_to_guardian' => false,
                'status' => ExamStatus::Draft,
                'created_by' => $actor->id,
                'teacher_id' => $assignment->user_id,
            ]);

            if ($sourceExam !== null) {
                foreach ($sourceExam->questions as $q) {
                    /** @var ExamQuestion $copied */
                    $copied = ExamQuestion::query()->create([
                        'exam_id' => $exam->id,
                        'type' => $q->type,
                        'body' => $q->body,
                        'is_rtl' => $q->is_rtl,
                        'image_path' => $q->image_path,
                        'sort_order' => $q->sort_order,
                        'answer_key' => $q->answer_key,
                    ]);
                    foreach ($q->options as $opt) {
                        ExamQuestionOption::query()->create([
                            'exam_question_id' => $copied->id,
                            'label' => $opt->label,
                            'body' => $opt->body,
                            'sort_order' => $opt->sort_order,
                        ]);
                    }
                }
            }

            $program->forceFill(['exam_id' => $exam->id])->save();

            $this->audit->record('remedial.cbt_exam_created', $program, null, [
                'exam_id' => $exam->id,
                'source_exam_id' => $sourceExam?->id,
                'student_count' => count($studentIds),
            ], $actor->id);

            return $exam;
        });
    }

    /**
     * Pratinjau nilai CBT peserta sebelum ditarik ke `remedial_score`, menandai sesi tidak lengkap.
     *
     * @return array{
     *   exam_id: int,
     *   exam_title: string,
     *   exam_status: string,
     *   can_pull: bool,
     *   incomplete_count: int,
     *   items: list<array{
     *     participant_id: int,
     *     student_name: string,
     *     session_status: string|null,
     *     cbt_score: int|null,
     *     incomplete: bool,
     *     current_remedial_score: string|null
     *   }>
     * }|null
     *
     * @throws AuthorizationException
     */
    public function previewScores(RemedialProgram $program, User $actor): ?array
    {
        $program->loadMissing(['exam', 'participants.student:id,name', 'teachingAssignment.classroom']);
        $this->authorize($program, $actor);

        $exam = $program->exam;
        if ($exam === null) {
            return null;
        }

        $sessions = ExamSession::query()
            ->with('result')
            ->where('exam_id', $exam->id)
            ->get()
            ->keyBy('student_id');

        $items = [];
        $incompleteCount = 0;

        foreach ($program->participants as $p) {
            if ($p->status === RemedialParticipantStatus::Excluded) {
                continue;
            }
            /** @var ExamSession|null $session */
            $session = $sessions->get($p->student_id);
            $result = $session?->result;
            $complete = $session !== null
                && $session->status->isFinished()
                && $result !== null
                && $result->status === ExamResultStatus::Final
                && $result->score !== null;

            if (! $complete) {
                $incompleteCount++;
            }

            $items[] = [
                'participant_id' => $p->id,
                'student_name' => $p->student->name,
                'session_status' => $session?->status->value,
                'cbt_score' => $complete ? $result->score : null,
                'incomplete' => ! $complete,
                'current_remedial_score' => $p->remedial_score,
            ];
        }

        return [
            'exam_id' => $exam->id,
            'exam_title' => $exam->title,
            'exam_status' => $exam->status->value,
            'can_pull' => $exam->status === ExamStatus::Finished,
            'incomplete_count' => $incompleteCount,
            'items' => $items,
        ];
    }

    /**
     * Menarik nilai CBT ke `remedial_score` secara idempoten setelah ujian CBT ditutup.
     *
     * @return array{pulled: int, incomplete: int}
     *
     * @throws AuthorizationException
     */
    public function pullScores(RemedialProgram $program, User $actor): array
    {
        $preview = $this->previewScores($program, $actor);
        if ($preview === null) {
            throw ValidationException::withMessages(['exam' => 'Program remedial ini belum terhubung ke ujian CBT.']);
        }
        if (! $preview['can_pull']) {
            throw ValidationException::withMessages(['exam' => 'Nilai hanya dapat ditarik setelah ujian CBT ditutup (closed).']);
        }

        $entries = [];
        foreach ($preview['items'] as $item) {
            if ($item['incomplete'] || $item['cbt_score'] === null) {
                continue;
            }
            $entries[] = [
                'participant_id' => $item['participant_id'],
                'status' => RemedialParticipantStatus::Scored->value,
                'remedial_score' => $item['cbt_score'],
            ];
        }

        if ($entries !== []) {
            $this->remedial->scoreParticipants($program, $entries, $actor);
        }

        $this->audit->record('remedial.cbt_scores_pulled', $program, null, [
            'exam_id' => $preview['exam_id'],
            'pulled' => count($entries),
            'incomplete' => $preview['incomplete_count'],
        ], $actor->id);

        return [
            'pulled' => count($entries),
            'incomplete' => $preview['incomplete_count'],
        ];
    }

    /**
     * @throws AuthorizationException
     */
    private function authorize(RemedialProgram $program, User $actor): void
    {
        $assignment = $program->teachingAssignment;
        $isOwner = $assignment->user_id === $actor->id && $actor->can(Permission::GradesInput->value);
        $isManager = $actor->can(Permission::GradesManage->value) && UnitScope::allows($actor, $assignment->classroom->unit_id);

        if (! $isOwner && ! $isManager) {
            throw new AuthorizationException('Anda tidak berhak mengelola CBT remedial untuk penugasan ini.');
        }
    }
}
