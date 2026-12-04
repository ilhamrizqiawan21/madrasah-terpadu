<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ExamResultStatus;
use App\Enums\ExamSessionStatus;
use App\Enums\ExamStatus;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Support\Paginated;
use App\Support\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman indeks lintas ujian untuk menu E-Learning: Bank Soal, Pantau Ujian, dan Hasil Ujian.
 */
class CbtOverviewController extends Controller
{
    public function questionBank(Request $request): Response
    {
        return $this->render($request, 'questions');
    }

    public function monitor(Request $request): Response
    {
        return $this->render($request, 'monitor');
    }

    public function results(Request $request): Response
    {
        return $this->render($request, 'results');
    }

    private function render(Request $request, string $mode): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $context = SchoolContext::resolve($request->session());
        $unitId = $request->filled('unit_id')
            ? $request->integer('unit_id')
            : ($context['unit'] !== null ? Unit::query()->where('code', $context['unit'])->value('id') : null);
        $unitId = is_int($unitId) ? $unitId : null;

        $subjectId = $request->integer('subject_id') ?: null;
        $status = trim($request->string('status')->toString());
        $search = trim($request->string('search')->toString());

        $query = Exam::query()
            ->visibleTo($actor)
            ->with(['subject:id,unit_id,code,name'])
            ->withCount([
                'questions',
                'sessions',
                'sessions as active_sessions_count' => fn (Builder $q) => $q->where('status', ExamSessionStatus::InProgress->value),
                'sessions as locked_sessions_count' => fn (Builder $q) => $q->where('status', ExamSessionStatus::Locked->value),
                'sessions as submitted_sessions_count' => fn (Builder $q) => $q->whereIn('status', [
                    ExamSessionStatus::Submitted->value,
                    ExamSessionStatus::AutoClosed->value,
                    ExamSessionStatus::ForceClosed->value,
                ]),
                'results as final_results_count' => fn (Builder $q) => $q->where('exam_results.status', ExamResultStatus::Final->value),
                'results as awaiting_essay_count' => fn (Builder $q) => $q->where('exam_results.status', ExamResultStatus::AwaitingEssay->value),
            ])
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('subject', fn (Builder $s) => $s->where('unit_id', $unitId)))
            ->when($subjectId !== null, fn (Builder $q) => $q->where('subject_id', $subjectId))
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', fn (Builder $q) => $q->where('title', 'like', "%{$search}%"));

        if ($mode === 'monitor') {
            $query->orderByRaw('CASE WHEN status = ? THEN 0 WHEN status = ? THEN 1 ELSE 2 END', [
                ExamStatus::Running->value,
                ExamStatus::Scheduled->value,
            ]);
        }

        $exams = $query
            ->orderByDesc('opens_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Exam $exam): array => [
                'id' => $exam->id,
                'title' => $exam->title,
                'subject' => $exam->subject->name,
                'subject_code' => $exam->subject->code,
                'status' => $exam->status->value,
                'status_label' => $exam->status->label(),
                'opens_at' => $exam->opens_at->toIso8601String(),
                'closes_at' => $exam->closes_at->toIso8601String(),
                'duration_minutes' => $exam->duration_minutes,
                'questions_count' => (int) ($exam->questions_count ?? 0),
                'active_sessions_count' => (int) ($exam->active_sessions_count ?? 0),
                'locked_sessions_count' => (int) ($exam->locked_sessions_count ?? 0),
                'submitted_sessions_count' => (int) ($exam->submitted_sessions_count ?? 0),
                'final_results_count' => (int) ($exam->final_results_count ?? 0),
                'awaiting_essay_count' => (int) ($exam->awaiting_essay_count ?? 0),
                'can_edit' => $actor->can('update', $exam),
                'can_delete' => $actor->can('delete', $exam) && ! $exam->isLocked() && (int) ($exam->sessions_count ?? 0) === 0,
            ]);

        $subjects = Subject::query()
            ->visibleTo($actor)
            ->where('is_active', true)
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (Subject $s): array => ['id' => $s->id, 'label' => "{$s->name} ({$s->code})"])
            ->values()
            ->all();

        return Inertia::render('admin/cbt/overview', [
            'mode' => $mode,
            'exams' => Paginated::props($exams),
            'subjects' => $subjects,
            'statuses' => array_map(fn (ExamStatus $s): array => [
                'value' => $s->value,
                'label' => $s->label(),
            ], ExamStatus::cases()),
            'filters' => [
                'unit_id' => $unitId,
                'subject_id' => $subjectId,
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }
}
