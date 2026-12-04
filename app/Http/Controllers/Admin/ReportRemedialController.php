<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\RemedialCapMode;
use App\Enums\RemedialComponent;
use App\Enums\RemedialMethod;
use App\Enums\RemedialParticipantStatus;
use App\Enums\RemedialProgramStatus;
use App\Enums\ReportTerm;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\RemedialParticipant;
use App\Models\RemedialProgram;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\ReportGrades\GradeSheetBuilder;
use App\Services\ReportGrades\RemedialCbtService;
use App\Services\ReportGrades\RemedialService;
use App\Support\UnitScope;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Layar guru Rapor › Remedial (ADR-051 / T-2103): daftar program, panel "Perlu remedial",
 * buat program, input nilai cepat, keluarkan peserta, dan catat bimbingan.
 */
final class ReportRemedialController extends Controller
{
    public function __construct(
        private readonly RemedialService $remedial,
        private readonly GradeSheetBuilder $sheets,
        private readonly RemedialCbtService $cbt,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $assignmentsQuery = TeachingAssignment::query()
            ->with(['classroom.unit:id,code,remedial_cap_mode', 'subject:id,name', 'teacher:id,name'])
            ->when($activeYearId !== null, static fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->orderBy('classroom_id')
            ->orderBy('subject_id');

        if (! $actor->can(Permission::GradesManage->value)) {
            $assignmentsQuery->where('user_id', $actor->id);
        } else {
            $boundUnit = UnitScope::boundUnitId($actor);
            if ($boundUnit !== null) {
                $assignmentsQuery->whereHas('classroom', static fn ($cq) => $cq->where('unit_id', $boundUnit));
            }
        }

        /** @var EloquentCollection<int, TeachingAssignment> $assignments */
        $assignments = $assignmentsQuery->get();
        $assignmentIds = $assignments->modelKeys();

        $termFilter = $request->string('term')->toString();
        $termEnum = ReportTerm::tryFrom($termFilter) ?? ReportTerm::Mid;
        $statusFilter = $request->string('status')->toString();
        $assignmentFilter = $request->integer('assignment_id') ?: null;

        $programs = $assignmentIds === []
            ? collect()
            : RemedialProgram::query()
                ->with([
                    'teachingAssignment.classroom:id,name',
                    'teachingAssignment.subject:id,name',
                    'assessmentScope:id,sequence,summary,kktp',
                ])
                ->withCount([
                    'participants as total_participants' => static fn ($q) => $q->where('status', '!=', RemedialParticipantStatus::Excluded->value),
                    'participants as scored_count' => static fn ($q) => $q->where('status', RemedialParticipantStatus::Scored->value),
                ])
                ->whereIn('teaching_assignment_id', $assignmentIds)
                ->when($assignmentFilter !== null, static fn ($q) => $q->where('teaching_assignment_id', $assignmentFilter))
                ->when(ReportTerm::tryFrom($termFilter) !== null, static fn ($q) => $q->where('term', $termFilter))
                ->when(RemedialProgramStatus::tryFrom($statusFilter) !== null, static fn ($q) => $q->where('status', $statusFilter))
                ->orderByDesc('id')
                ->limit(100)
                ->get();

        // Saran komponen "Perlu remedial" (kueri batch lewat GradeSheetBuilder::buildMany, tanpa N+1).
        $builtSheets = $this->sheets->buildMany($assignments, $termEnum);
        $suggestions = [];
        $masteryDecisions = RemedialParticipant::query()
            ->with('program')
            ->where('status', '!=', RemedialParticipantStatus::Excluded->value)
            ->whereHas('program', fn ($q) => $q->whereIn('teaching_assignment_id', $assignmentIds)->where('term', $termEnum->value))
            ->orderBy('id')->get()->mapWithKeys(static fn (RemedialParticipant $p): array => [
                implode(':', [$p->program->teaching_assignment_id, $p->student_id, $p->program->component->value, $p->program->assessment_scope_id ?? 0]) => $p->mastery_override,
            ]);
        foreach ($assignments as $assignment) {
            $sheet = $builtSheets[$assignment->id] ?? null;
            if ($sheet === null || $sheet['submitted_at'] !== null || $sheet['locked']) {
                continue;
            }
            $kktp = $sheet['config']['kktp'];

            foreach ($sheet['scopes'] as $scope) {
                if (! $scope['counted']) {
                    continue;
                }
                $belowCount = 0;
                foreach ($sheet['students'] as $stu) {
                    if ($masteryDecisions->get(implode(':', [$assignment->id, $stu['student_id'], 'scope', $scope['id']])) === true) {
                        continue;
                    }
                    $sc = $stu['scores'][$scope['id']] ?? null;
                    if ($masteryDecisions->get(implode(':', [$assignment->id, $stu['student_id'], 'scope', $scope['id']])) === false || ($sc !== null && is_numeric($sc) && bccomp($sc, (string) $scope['kktp'], 2) < 0)) {
                        $belowCount++;
                    }
                }
                if ($belowCount > 0) {
                    $suggestions[] = [
                        'teaching_assignment_id' => $assignment->id,
                        'classroom' => $assignment->classroom->name,
                        'subject' => $assignment->subject->name,
                        'term' => $termEnum->value,
                        'component' => RemedialComponent::Scope->value,
                        'assessment_scope_id' => $scope['id'],
                        'component_label' => "LM {$scope['sequence']}: {$scope['summary']}",
                        'kktp' => $scope['kktp'],
                        'below_count' => $belowCount,
                    ];
                }
            }

            $testField = $termEnum === ReportTerm::Mid ? 'mid_test' : 'final_test';
            $testComp = $termEnum === ReportTerm::Mid ? RemedialComponent::MidTest : RemedialComponent::FinalTest;
            $testBelow = 0;
            foreach ($sheet['students'] as $stu) {
                if ($masteryDecisions->get(implode(':', [$assignment->id, $stu['student_id'], $testComp->value, 0])) === true) {
                    continue;
                }
                $sc = $stu[$testField];
                if ($masteryDecisions->get(implode(':', [$assignment->id, $stu['student_id'], $testComp->value, 0])) === false || ($sc !== null && is_numeric($sc) && bccomp($sc, (string) $kktp, 2) < 0)) {
                    $testBelow++;
                }
            }
            if ($testBelow > 0) {
                $suggestions[] = [
                    'teaching_assignment_id' => $assignment->id,
                    'classroom' => $assignment->classroom->name,
                    'subject' => $assignment->subject->name,
                    'term' => $termEnum->value,
                    'component' => $testComp->value,
                    'assessment_scope_id' => null,
                    'component_label' => $testComp->label(),
                    'kktp' => $kktp,
                    'below_count' => $testBelow,
                ];
            }
        }

        return Inertia::render('admin/remedial/index', [
            'programs' => $programs->map(static fn (RemedialProgram $p): array => [
                'id' => $p->id,
                'classroom' => $p->teachingAssignment->classroom->name,
                'subject' => $p->teachingAssignment->subject->name,
                'term' => $p->term->value,
                'term_label' => $p->term->label(),
                'component' => $p->component->value,
                'component_label' => $p->assessmentScope !== null
                    ? "LM {$p->assessmentScope->sequence}: {$p->assessmentScope->summary}"
                    : $p->component->label(),
                'method' => $p->method->value,
                'method_label' => $p->method->label(),
                'scheduled_on' => $p->scheduled_on?->toDateString(),
                'status' => $p->status->value,
                'status_label' => $p->status->label(),
                'total_participants' => (int) $p->getAttribute('total_participants'),
                'scored_count' => (int) $p->getAttribute('scored_count'),
            ])->values()->all(),
            'suggestions' => $suggestions,
            'assignments' => $assignments->map(static fn (TeachingAssignment $a): array => [
                'id' => $a->id,
                'label' => "{$a->classroom->name} · {$a->subject->name}",
                'scopes' => ($builtSheets[$a->id]['scopes'] ?? []),
            ])->values()->all(),
            'filters' => [
                'assignment_id' => $assignmentFilter,
                'term' => $termEnum->value,
                'status' => $statusFilter,
            ],
            'methods' => array_map(static fn (RemedialMethod $m): array => [
                'value' => $m->value,
                'label' => $m->label(),
                'disabled' => false,
            ], RemedialMethod::cases()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'teaching_assignment_id' => ['required', 'integer', 'exists:teaching_assignments,id'],
            'term' => ['required', 'string', Rule::in(array_column(ReportTerm::cases(), 'value'))],
            'component' => ['required', 'string', Rule::in(array_column(RemedialComponent::cases(), 'value'))],
            'assessment_scope_id' => ['nullable', 'integer', 'exists:assessment_scopes,id'],
            'method' => ['required', 'string', Rule::in(array_column(RemedialMethod::cases(), 'value'))],
            'scheduled_on' => ['nullable', 'date_format:Y-m-d'],
            'instructions' => ['nullable', 'string', 'max:1000'],
        ]);

        $assignment = TeachingAssignment::query()->findOrFail((int) $data['teaching_assignment_id']);
        $program = $this->remedial->createProgram($assignment, [
            'term' => (string) $data['term'],
            'component' => (string) $data['component'],
            'assessment_scope_id' => isset($data['assessment_scope_id']) ? (int) $data['assessment_scope_id'] : null,
            'method' => (string) $data['method'],
            'scheduled_on' => isset($data['scheduled_on']) ? (string) $data['scheduled_on'] : null,
            'instructions' => isset($data['instructions']) ? (string) $data['instructions'] : null,
        ], $actor);

        return to_route('admin.remedial.show', $program)->with('success', 'Program remedial berhasil dibuat.');
    }

    public function show(Request $request, RemedialProgram $program): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $program->loadMissing([
            'teachingAssignment.classroom.unit',
            'teachingAssignment.subject',
            'assessmentScope',
            'participants.student:id,nis,name',
        ]);

        $assignment = $program->teachingAssignment;
        $isOwner = $assignment->user_id === $actor->id && $actor->can(Permission::GradesInput->value);
        $isManager = $actor->can(Permission::GradesManage->value) && UnitScope::allows($actor, $assignment->classroom->unit_id);
        abort_unless($isOwner || $isManager, 403);

        $kktp = $this->remedial->resolveKktp($assignment, $program->component, $program->assessmentScope);
        /** @var RemedialCapMode $capMode */
        $capMode = $assignment->classroom->unit->remedial_cap_mode ?? RemedialCapMode::Unlimited;

        $cbtPreview = $program->method === RemedialMethod::Cbt && $program->exam_id !== null
            ? $this->cbt->previewScores($program, $actor)
            : null;
        $sourceExams = $program->method === RemedialMethod::Cbt && $program->exam_id === null
            ? Exam::query()
                ->where('subject_id', $assignment->subject_id)
                ->whereNull('student_ids')
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'title'])
                ->map(static fn (Exam $e): array => ['value' => (string) $e->id, 'label' => $e->title])
                ->values()
                ->all()
            : [];

        return Inertia::render('admin/remedial/show', [
            'program' => [
                'id' => $program->id,
                'classroom' => $assignment->classroom->name,
                'subject' => $assignment->subject->name,
                'term' => $program->term->value,
                'term_label' => $program->term->label(),
                'component' => $program->component->value,
                'component_label' => $program->assessmentScope !== null
                    ? "LM {$program->assessmentScope->sequence}: {$program->assessmentScope->summary}"
                    : $program->component->label(),
                'method' => $program->method->value,
                'method_label' => $program->method->label(),
                'scheduled_on' => $program->scheduled_on?->toDateString(),
                'instructions' => $program->instructions,
                'status' => $program->status->value,
                'status_label' => $program->status->label(),
                'kktp' => $kktp,
                'cap_mode' => $capMode->value,
                'cap_mode_label' => $capMode->label(),
                'exam_id' => $program->exam_id,
            ],
            'cbtPreview' => $cbtPreview,
            'sourceExams' => $sourceExams,
            'participants' => $program->participants->map(static fn (RemedialParticipant $p): array => [
                'id' => $p->id,
                'student_id' => $p->student_id,
                'nis' => $p->student->nis,
                'name' => $p->student->name,
                'original_score' => $p->original_score,
                'remedial_score' => $p->remedial_score,
                'applied_score' => $p->applied_score,
                'attempt' => $p->attempt,
                'status' => $p->status->value,
                'status_label' => $p->status->label(),
                'note' => $p->note,
                'guidance_note' => $p->guidance_note,
                'mastery_override' => $p->mastery_override,
            ])->values()->all(),
        ]);
    }

    public function saveScores(Request $request, RemedialProgram $program): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.participant_id' => ['required', 'integer'],
            'entries.*.status' => ['required', 'string', Rule::in(array_column(RemedialParticipantStatus::cases(), 'value'))],
            'entries.*.remedial_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'entries.*.note' => ['nullable', 'string', 'max:500'],
            'entries.*.mastery_override' => ['nullable', 'boolean'],
        ]);

        /** @var list<array{participant_id: int, status: string, remedial_score?: string|int|float|null, note?: string|null}> $entries */
        $entries = $data['entries'];
        $this->remedial->scoreParticipants($program, $entries, $actor);

        return back()->with('success', 'Nilai remedial berhasil disimpan.');
    }

    public function excludeParticipant(Request $request, RemedialParticipant $participant): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->remedial->excludeParticipant($participant, (string) $data['reason'], $actor);

        return back()->with('success', 'Peserta dikeluarkan dari program remedial.');
    }

    public function recordGuidance(Request $request, RemedialParticipant $participant): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'guidance_note' => ['required', 'string', 'max:1000'],
        ]);

        $this->remedial->recordGuidance($participant, (string) $data['guidance_note'], $actor);

        return back()->with('success', 'Catatan bimbingan berhasil disimpan.');
    }

    public function createCbtExam(Request $request, RemedialProgram $program): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'source_exam_id' => ['nullable', 'integer', 'exists:exams,id'],
        ]);

        $exam = $this->cbt->createExamForProgram(
            $program,
            isset($data['source_exam_id']) ? (int) $data['source_exam_id'] : null,
            $actor,
        );

        return back()->with('success', "Ujian CBT remedial '{$exam->title}' berhasil dibuat.");
    }

    public function pullCbtScores(Request $request, RemedialProgram $program): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $this->cbt->pullScores($program, $actor);

        return back()->with('success', "{$result['pulled']} nilai CBT berhasil ditarik (sesi belum lengkap: {$result['incomplete']}).");
    }
}
