<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Grading\AchievementResolver;
use App\Domain\Grading\CompetencyDescriber;
use App\Enums\Permission;
use App\Enums\ReportTerm;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\GradeSubmission;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\GradeEntryService;
use App\Services\ReportGrades\GradeSheetBuilder;
use App\Services\ReportGrades\RdmTemplateExport;
use App\Support\Paginated;
use App\Support\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * E-Learning > Penilaian Rapor (ADR-043, T-1802): guru mengisi nilai sumatif LM, tes STS,
 * dan tes SAS/SAT per penugasan mengajar, lalu mengirimnya ke wali kelas.
 */
class ReportGradeController extends Controller
{
    public function __construct(
        private readonly GradeSheetBuilder $sheets,
        private readonly GradeEntryService $entries,
        private readonly RdmTemplateExport $rdm,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $context = SchoolContext::resolve($request->session());
        $yearId = $context['academicYearId'] ?? AcademicYear::query()->where('is_active', true)->value('id');
        $unitId = $context['unit'] !== null ? Unit::query()->where('code', $context['unit'])->value('id') : null;
        $search = trim($request->string('search')->toString());

        $paginator = TeachingAssignment::query()
            ->with(['subject:id,code,name', 'classroom:id,name,grade,homeroom_teacher_id', 'teacher:id,name'])
            ->select('teaching_assignments.*')
            ->withCount('assessmentScopes')
            ->where('teaching_assignments.academic_year_id', $yearId)
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('classroom', fn (Builder $c) => $c->where('unit_id', $unitId)))
            ->when(! $user->can(Permission::GradesManage->value), fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('teaching_assignments.user_id', $user->id)
                ->orWhereHas('classroom', fn (Builder $c) => $c->where('homeroom_teacher_id', $user->id))))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('subject', fn (Builder $s) => $s->where('name', 'like', "%{$search}%"))
                ->orWhereHas('classroom', fn (Builder $c) => $c->where('name', 'like', "%{$search}%"))
                ->orWhereHas('teacher', fn (Builder $t) => $t->where('name', 'like', "%{$search}%"))))
            ->join('classrooms', 'classrooms.id', '=', 'teaching_assignments.classroom_id')
            ->join('subjects', 'subjects.id', '=', 'teaching_assignments.subject_id')
            ->orderBy('classrooms.name')
            ->orderBy('subjects.report_position')
            ->orderBy('subjects.name')
            ->paginate(25)
            ->withQueryString();

        $submissions = GradeSubmission::query()
            ->whereIn('teaching_assignment_id', $paginator->getCollection()->pluck('id'))
            ->get(['teaching_assignment_id', 'term'])
            ->groupBy('teaching_assignment_id');

        $paginator->through(fn (TeachingAssignment $a): array => [
            'id' => $a->id,
            'subject' => $a->subject->name,
            'classroom' => $a->classroom->name,
            'teacher' => $a->teacher->name,
            'scopes_count' => (int) $a->getAttribute('assessment_scopes_count'),
            'mid_submitted' => ($submissions->get($a->id) ?? collect())->contains('term', ReportTerm::Mid),
            'final_submitted' => ($submissions->get($a->id) ?? collect())->contains('term', ReportTerm::Final),
            'can_edit' => $user->can('editGrades', $a),
        ]);

        return Inertia::render('admin/report-grades/index', [
            'assignments' => Paginated::props($paginator),
            'filters' => ['search' => $search],
        ]);
    }

    public function show(Request $request, TeachingAssignment $assignment): Response
    {
        Gate::authorize('viewGrades', $assignment);
        $user = $this->user($request);
        $term = ReportTerm::tryFrom($request->string('term')->toString()) ?? ReportTerm::Mid;
        $assignment->load(['subject:id,code,name', 'classroom:id,name,grade', 'teacher:id,name', 'academicYear']);
        $sheet = $this->sheets->build($assignment, $term);
        $semester = $assignment->academicYear->semester;

        return Inertia::render('admin/report-grades/show', [
            'assignment' => [
                'id' => $assignment->id,
                'subject' => $assignment->subject->name,
                'classroom' => $assignment->classroom->name,
                'teacher' => $assignment->teacher->name,
                'academic_year' => $assignment->academicYear->label(),
            ],
            'term' => $term->value,
            'terms' => array_map(fn (ReportTerm $t): array => ['value' => $t->value, 'label' => $t->label($semester), 'code' => $t->code($semester)], ReportTerm::cases()),
            'sheet' => $sheet,
            'intervals' => AchievementResolver::intervals($sheet['config']['kktp']),
            'objectives' => LearningObjective::query()
                ->where('subject_id', $assignment->subject_id)
                ->where('grade', $assignment->classroom->grade)
                ->orderBy('code')
                ->get(['id', 'code', 'description'])
                ->map(fn (LearningObjective $o): array => ['id' => $o->id, 'label' => "{$o->code} — {$o->description}", 'description' => $o->description])
                ->all(),
            'descriptionMax' => CompetencyDescriber::MAX_LENGTH,
            'can' => [
                'edit' => $user->can('editGrades', $assignment),
                'reopen' => $user->can('reopenGrades', $assignment),
            ],
        ]);
    }

    public function updateConfig(Request $request, TeachingAssignment $assignment): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $weight = ['required', 'integer', 'min:0', 'max:100'];
        $data = $request->validate([
            'kktp' => ['required', 'integer', 'min:1', 'max:100'],
            'mid_weight_summative' => $weight,
            'mid_weight_test' => $weight,
            'final_weight_summative' => $weight,
            'final_weight_mid_test' => $weight,
            'final_weight_final_test' => $weight,
        ], [], [
            'kktp' => 'KKTP',
            'mid_weight_summative' => 'bobot sumatif STS',
            'mid_weight_test' => 'bobot tes STS',
            'final_weight_summative' => 'bobot sumatif akhir',
            'final_weight_mid_test' => 'bobot tes STS di rapor akhir',
            'final_weight_final_test' => 'bobot tes akhir',
        ]);

        $this->entries->saveConfig($this->user($request), $assignment, array_map('intval', $data));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'KKTP dan bobot disimpan.']);

        return back();
    }

    public function storeScope(Request $request, TeachingAssignment $assignment): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $this->entries->addScope($this->user($request), $assignment, $this->scopeData($request, $assignment));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lingkup materi ditambahkan.']);

        return back();
    }

    public function updateScope(Request $request, TeachingAssignment $assignment, AssessmentScope $scope): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        abort_unless($scope->teaching_assignment_id === $assignment->id, 404);
        $this->entries->updateScope($this->user($request), $scope, $this->scopeData($request, $assignment));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lingkup materi diperbarui.']);

        return back();
    }

    public function destroyScope(Request $request, TeachingAssignment $assignment, AssessmentScope $scope): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        abort_unless($scope->teaching_assignment_id === $assignment->id, 404);
        $this->entries->deleteScope($this->user($request), $scope);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lingkup materi dihapus.']);

        return back();
    }

    public function updateScores(Request $request, TeachingAssignment $assignment): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $score = ['nullable', 'numeric', 'min:0', 'max:100'];
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'entries' => ['present', 'array', 'max:200'],
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.scores' => ['present', 'array'],
            'entries.*.scores.*' => $score,
            'entries.*.test' => $score,
        ], [], [
            'entries.*.scores.*' => 'nilai sumatif',
            'entries.*.test' => 'nilai tes',
        ]);

        $changed = $this->entries->saveScores(
            $this->user($request),
            $assignment,
            ReportTerm::from($data['term']),
            array_values(array_map(fn (array $e): array => [
                'student_id' => (int) $e['student_id'],
                'scores' => $e['scores'],
                'test' => $e['test'] ?? null,
            ], $data['entries'])),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => $changed === 0 ? 'Tidak ada nilai yang berubah.' : "{$changed} nilai disimpan."]);

        return back();
    }

    public function updateDescription(Request $request, TeachingAssignment $assignment, Student $student): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'description' => ['nullable', 'string', 'max:'.CompetencyDescriber::MAX_LENGTH],
        ], [], ['description' => 'deskripsi capaian']);

        $this->entries->saveOverride($this->user($request), $assignment, $student, ReportTerm::from($data['term']), $data['description'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deskripsi capaian disimpan.']);

        return back();
    }

    public function submit(Request $request, TeachingAssignment $assignment): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $data = $request->validate(['term' => ['required', Rule::enum(ReportTerm::class)]]);
        $this->entries->submit($this->user($request), $assignment, ReportTerm::from($data['term']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Nilai dikirim ke wali kelas.']);

        return back();
    }

    public function reopen(Request $request, TeachingAssignment $assignment): RedirectResponse
    {
        Gate::authorize('reopenGrades', $assignment);
        $data = $request->validate(['term' => ['required', Rule::enum(ReportTerm::class)]]);
        $this->entries->reopen($this->user($request), $assignment, ReportTerm::from($data['term']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kiriman nilai dibuka kembali.']);

        return back();
    }

    /**
     * Unduh nilai dalam tata letak template RDM (T-1803): `jenis=sumatif` (sheet SUM n)
     * atau `jenis=tes` (sheet STS/SAS/SAT sesuai `term`).
     */
    public function exportRdm(Request $request, TeachingAssignment $assignment): BinaryFileResponse
    {
        Gate::authorize('viewGrades', $assignment);
        $data = $request->validate([
            'jenis' => ['required', Rule::in(['sumatif', 'tes'])],
            'term' => ['required_if:jenis,tes', Rule::enum(ReportTerm::class)],
        ]);
        $assignment->load(['subject:id,name', 'classroom:id,name']);
        $term = ReportTerm::tryFrom((string) ($data['term'] ?? '')) ?? ReportTerm::Mid;

        [$path, $kind] = $data['jenis'] === 'sumatif'
            ? [$this->rdm->summative($assignment), 'Sumatif']
            : [$this->rdm->test($assignment, $term), $this->rdm->code($assignment, $term)];
        $name = preg_replace('/[^A-Za-z0-9.-]+/', '_', "RDM_{$kind}_{$assignment->classroom->name}_{$assignment->subject->name}");

        return response()->download($path, "{$name}.xlsx")->deleteFileAfterSend();
    }

    /**
     * @return array{summary: string, kktp: int, include_in_mid: bool, learning_objective_id: int|null}
     */
    private function scopeData(Request $request, TeachingAssignment $assignment): array
    {
        $data = $request->validate([
            'summary' => ['required', 'string', 'max:500'],
            'kktp' => ['required', 'integer', 'min:1', 'max:100'],
            'include_in_mid' => ['required', 'boolean'],
            'learning_objective_id' => ['nullable', 'integer', Rule::exists('learning_objectives', 'id')->where('subject_id', $assignment->subject_id)],
        ], [], [
            'summary' => 'ringkasan lingkup materi',
            'kktp' => 'KKTP',
            'learning_objective_id' => 'tujuan pembelajaran',
        ]);

        return [
            'summary' => trim((string) $data['summary']),
            'kktp' => (int) $data['kktp'],
            'include_in_mid' => (bool) $data['include_in_mid'],
            'learning_objective_id' => isset($data['learning_objective_id']) ? (int) $data['learning_objective_id'] : null,
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
