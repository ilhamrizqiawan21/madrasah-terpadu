<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Grading\AchievementResolver;
use App\Domain\Grading\CompetencyDescriber;
use App\Enums\Permission;
use App\Enums\ReportTerm;
use App\Http\Controllers\Controller;
use App\Models\AssessmentScope;
use App\Models\GradeSubmission;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\ReportGrades\GradeEntryService;
use App\Services\ReportGrades\GradeImportService;
use App\Services\ReportGrades\GradeSheetBuilder;
use App\Services\ReportGrades\RdmImportService;
use App\Services\ReportGrades\RdmTemplateExport;
use App\Services\ReportGrades\ReportContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * E-Learning > Rapor > Penilaian (ADR-043, alur rapor-sts): guru memilih mapel-kelas, lalu
 * Bobot → Sumatif (tambah LM + nilai) → Tes STS/SAS → Penilaian (nilai rapor & capaian) → Kirim.
 */
class ReportGradeController extends Controller
{
    public function __construct(
        private readonly GradeSheetBuilder $sheets,
        private readonly GradeEntryService $entries,
        private readonly RdmTemplateExport $rdm,
    ) {}

    /** Daftar mapel yang diampu, dikelompokkan per mapel, tiap kelas dengan status kirim. */
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $context = ReportContext::from($request);
        $all = $user->can(Permission::GradesManage->value);

        $assignments = TeachingAssignment::query()
            ->with(['subject:id,code,name,report_position', 'classroom:id,name,grade', 'teacher:id,name'])
            ->withCount('assessmentScopes')
            ->where('academic_year_id', $context->academicYearId)
            ->whereHas('classroom', fn (Builder $c) => $c
                ->where('is_active', true)
                ->when($context->unitId !== null, fn (Builder $q) => $q->where('unit_id', $context->unitId)))
            ->when(! $all, fn (Builder $q) => $q->where('user_id', $user->id))
            ->get();

        $submitted = GradeSubmission::query()
            ->whereIn('teaching_assignment_id', $assignments->modelKeys())
            ->where('term', $context->term->value)
            ->pluck('teaching_assignment_id')
            ->flip();

        $groups = $assignments
            ->groupBy('subject_id')
            ->map(fn ($items): array => [
                'subject' => $items->first()->subject->name,
                'code' => $items->first()->subject->code,
                'position' => $items->first()->subject->report_position,
                'items' => array_values($items
                    ->sortBy(fn (TeachingAssignment $a): string => sprintf('%03d %s', (int) $a->classroom->grade, $a->classroom->name))
                    ->map(fn (TeachingAssignment $a): array => [
                        'id' => $a->id,
                        'classroom' => $a->classroom->name,
                        'teacher' => $a->teacher->name,
                        'scopes_count' => (int) $a->getAttribute('assessment_scopes_count'),
                        'submitted' => $submitted->has($a->id),
                    ])->all()),
            ])
            ->sortBy(fn (array $g): string => sprintf('%05d %s', $g['position'], mb_strtoupper($g['subject'])))
            ->values()
            ->all();

        return Inertia::render('admin/report-grades/index', [
            'groups' => $groups,
            'term' => $context->term->value,
            'terms' => $context->terms(),
            'showTeacher' => $all,
        ]);
    }

    /** Penilaian: ringkasan nilai rapor + capaian kompetensi per siswa, lalu kirim. */
    public function show(Request $request, TeachingAssignment $assignment): Response
    {
        Gate::authorize('viewGrades', $assignment);
        [$term, $sheet] = $this->sheet($request, $assignment);

        return Inertia::render('admin/report-grades/assessment', [
            ...$this->shared($request, $assignment, $term, $sheet),
            'students' => array_map(fn (array $s): array => [
                'student_id' => $s['student_id'],
                'nisn' => $s['nisn'],
                'nis' => $s['nis'],
                'name' => $s['name'],
                'average' => $s['average'],
                'test' => $term === ReportTerm::Mid ? $s['mid_test'] : $s['final_test'],
                'mid_test' => $s['mid_test'],
                'remedial_originals' => $s['remedial_originals'],
                'report_score' => $s['report_score'],
                'achievement' => $s['achievement'],
                'achievement_label' => $s['achievement_label'],
                'description' => $s['description'],
                'description_edited' => $s['description_edited'],
                'status' => $s['status'],
            ], $sheet['students']),
            'descriptionMax' => CompetencyDescriber::MAX_LENGTH,
        ]);
    }

    /** Bobot: KKTP mapel dan bobot komponen nilai rapor. */
    public function weights(Request $request, TeachingAssignment $assignment): Response
    {
        Gate::authorize('viewGrades', $assignment);
        [$term, $sheet] = $this->sheet($request, $assignment);

        return Inertia::render('admin/report-grades/weights', [
            ...$this->shared($request, $assignment, $term, $sheet),
            'config' => $sheet['config'],
            'defaultKktp' => $this->sheets->defaultKktp($assignment),
            'submittedTerms' => array_map(fn (ReportTerm $t): string => $t->value, $this->entries->submittedTerms($assignment)),
        ]);
    }

    /** Sumatif: tabel nilai per lingkup materi; LM ditambah/diubah lewat modal beserta nilainya. */
    public function summative(Request $request, TeachingAssignment $assignment): Response
    {
        Gate::authorize('viewGrades', $assignment);
        [$term, $sheet] = $this->sheet($request, $assignment);
        $assignment->loadMissing('classroom:id,name,grade');

        return Inertia::render('admin/report-grades/summative', [
            ...$this->shared($request, $assignment, $term, $sheet),
            'scopes' => $sheet['scopes'],
            'students' => array_map(fn (array $s): array => [
                'student_id' => $s['student_id'],
                'nisn' => $s['nisn'],
                'nis' => $s['nis'],
                'name' => $s['name'],
                'gender' => $s['gender'],
                'scores' => $s['scores'],
                'average' => $s['average'],
            ], $sheet['students']),
            'defaultKktp' => $sheet['config']['kktp'],
            'objectives' => LearningObjective::query()
                ->where('subject_id', $assignment->subject_id)
                ->where('grade', $assignment->classroom->grade)
                ->orderBy('code')
                ->get(['id', 'code', 'description'])
                ->map(fn (LearningObjective $o): array => ['id' => $o->id, 'label' => "{$o->code} — {$o->description}", 'description' => $o->description])
                ->all(),
            'lockedScopeIds' => $this->lockedScopeIds($assignment, $sheet['scopes']),
        ]);
    }

    /** Tes: nilai tes STS (atau SAS/SAT) per siswa dengan keterangan tercapai. */
    public function tests(Request $request, TeachingAssignment $assignment): Response
    {
        Gate::authorize('viewGrades', $assignment);
        [$term, $sheet] = $this->sheet($request, $assignment);

        return Inertia::render('admin/report-grades/tests', [
            ...$this->shared($request, $assignment, $term, $sheet),
            'students' => array_map(fn (array $s): array => [
                'student_id' => $s['student_id'],
                'nisn' => $s['nisn'],
                'nis' => $s['nis'],
                'name' => $s['name'],
                'gender' => $s['gender'],
                'score' => $term === ReportTerm::Mid ? $s['mid_test'] : $s['final_test'],
            ], $sheet['students']),
            'testWeight' => $term === ReportTerm::Mid ? $sheet['weights']['mid_test'] : $sheet['weights']['final_test'],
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
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bobot dan KKTP disimpan.']);

        return back();
    }

    public function storeScope(Request $request, TeachingAssignment $assignment): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $this->entries->saveScopeWithScores($this->user($request), $assignment, null, $this->scopeData($request, $assignment), $this->scopeScores($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lingkup materi dan nilainya disimpan.']);

        return back();
    }

    public function updateScope(Request $request, TeachingAssignment $assignment, AssessmentScope $scope): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        abort_unless($scope->teaching_assignment_id === $assignment->id, 404);
        $this->entries->saveScopeWithScores($this->user($request), $assignment, $scope, $this->scopeData($request, $assignment), $this->scopeScores($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lingkup materi dan nilainya diperbarui.']);

        return back();
    }

    public function destroyScope(Request $request, TeachingAssignment $assignment, AssessmentScope $scope): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        abort_unless($scope->teaching_assignment_id === $assignment->id, 404);
        $this->entries->deleteScope($this->user($request), $scope);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lingkup materi dan nilainya dihapus.']);

        return back();
    }

    public function updateTests(Request $request, TeachingAssignment $assignment): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'scores' => ['present', 'array', 'max:200'],
            'scores.*' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ], [], ['scores.*' => 'nilai tes']);

        $entries = [];
        foreach ($data['scores'] as $studentId => $value) {
            $entries[] = ['student_id' => (int) $studentId, 'scores' => [], 'test' => $value];
        }
        $changed = $this->entries->saveScores($this->user($request), $assignment, ReportTerm::from($data['term']), $entries);
        Inertia::flash('toast', ['type' => 'success', 'message' => $changed === 0 ? 'Tidak ada nilai yang berubah.' : "{$changed} nilai tes disimpan."]);

        return back();
    }

    public function updateDescription(Request $request, TeachingAssignment $assignment, Student $student): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'description' => ['nullable', 'string', 'max:'.CompetencyDescriber::MAX_LENGTH],
        ], [], ['description' => 'capaian kompetensi']);

        $this->entries->saveOverride($this->user($request), $assignment, $student, ReportTerm::from($data['term']), $data['description'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => ($data['description'] ?? '') === '' ? 'Capaian dikembalikan ke otomatis.' : 'Capaian kompetensi disimpan.']);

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

    /** Batal kirim (FR-NIL-11): wali kelas rombel itu atau operator. */
    public function reopen(Request $request, TeachingAssignment $assignment): RedirectResponse
    {
        Gate::authorize('reopenGrades', $assignment);
        $data = $request->validate(['term' => ['required', Rule::enum(ReportTerm::class)]]);
        $this->entries->reopen($this->user($request), $assignment, ReportTerm::from($data['term']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kiriman nilai dibatalkan; guru bisa memperbaiki nilai.']);

        return back();
    }

    /** Template Excel nilai sumatif: satu sheet per SUM + satu sheet kosong untuk SUM baru. */
    public function summativeTemplate(Request $request, TeachingAssignment $assignment, GradeImportService $import): BinaryFileResponse
    {
        Gate::authorize('viewGrades', $assignment);
        $assignment->loadMissing(['subject:id,name', 'classroom:id,name']);

        return response()->download($import->summativeTemplate($assignment), $this->fileName("Template_Sumatif_{$assignment->classroom->name}_{$assignment->subject->name}"))->deleteFileAfterSend();
    }

    public function summativeImport(Request $request, TeachingAssignment $assignment, GradeImportService $import): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:2048'],
            'term' => ['required', Rule::enum(ReportTerm::class)],
        ], [], ['file' => 'berkas Excel']);
        $this->flashImport($import->importSummative($this->user($request), $assignment, $request->file('file')->getRealPath(), ReportTerm::from($data['term'])), 'nilai sumatif');

        return back();
    }

    public function testsTemplate(Request $request, TeachingAssignment $assignment, GradeImportService $import): BinaryFileResponse
    {
        Gate::authorize('viewGrades', $assignment);
        $term = ReportTerm::tryFrom($request->string('term')->toString()) ?? ReportTerm::Mid;
        $assignment->loadMissing(['subject:id,name', 'classroom:id,name']);

        return response()->download($import->testTemplate($assignment, $term), $this->fileName("Template_Tes_{$term->value}_{$assignment->classroom->name}_{$assignment->subject->name}"))->deleteFileAfterSend();
    }

    public function testsImport(Request $request, TeachingAssignment $assignment, GradeImportService $import): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:2048'],
            'term' => ['required', Rule::enum(ReportTerm::class)],
        ], [], ['file' => 'berkas Excel']);
        $this->flashImport($import->importTests($this->user($request), $assignment, ReportTerm::from($data['term']), $request->file('file')->getRealPath()), 'nilai tes');

        return back();
    }

    /**
     * Impor nilai dari berkas template RDM yang sudah diisi (ADR-080). `commit=0` hanya memeriksa dan
     * mengirim ringkasan; `commit=1` menyimpan.
     */
    public function rdmImport(Request $request, TeachingAssignment $assignment, RdmImportService $rdmImport): RedirectResponse
    {
        Gate::authorize('editGrades', $assignment);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:4096'],
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'commit' => ['sometimes', 'boolean'],
        ], [], ['file' => 'berkas RDM']);
        $result = $rdmImport->import($this->user($request), $assignment, $request->file('file')->getRealPath(), ReportTerm::from($data['term']), $request->boolean('commit'));

        if ($result['committed']) {
            $this->flashImport(['saved' => $result['saved'], 'created' => $result['created'], 'errors' => $result['errors']], 'nilai RDM');
        } else {
            Inertia::flash('rdm_preview', $result);
        }

        return back();
    }

    private function fileName(string $base): string
    {
        return preg_replace('/[^A-Za-z0-9.-]+/', '_', $base).'.xlsx';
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
     * @return array{0: ReportTerm, 1: array<string, mixed>}
     */
    private function sheet(Request $request, TeachingAssignment $assignment): array
    {
        $term = ReportTerm::tryFrom($request->string('term')->toString()) ?? ReportTerm::Mid;

        return [$term, $this->sheets->build($assignment, $term)];
    }

    /**
     * Data kepala halaman yang sama di Penilaian, Bobot, Sumatif, dan Tes.
     *
     * @param  array<string, mixed>  $sheet
     * @return array<string, mixed>
     */
    private function shared(Request $request, TeachingAssignment $assignment, ReportTerm $term, array $sheet): array
    {
        $user = $this->user($request);
        $assignment->loadMissing(['subject:id,code,name', 'classroom:id,name,grade', 'teacher:id,name', 'academicYear']);
        $semester = $assignment->academicYear->semester;
        /** @var array{kktp: int} $config */
        $config = $sheet['config'];

        return [
            'assignment' => [
                'id' => $assignment->id,
                'subject' => $assignment->subject->name,
                'classroom' => $assignment->classroom->name,
                'teacher' => $assignment->teacher->name,
                'academic_year' => $assignment->academicYear->label(),
            ],
            'term' => $term->value,
            'terms' => array_map(fn (ReportTerm $t): array => ['value' => $t->value, 'label' => $t->label($semester), 'code' => $t->code($semester)], ReportTerm::cases()),
            'weights' => $sheet['weights'],
            'kktp' => $config['kktp'],
            'intervals' => AchievementResolver::intervals($config['kktp']),
            'submittedAt' => $sheet['submitted_at'],
            'locked' => $sheet['locked'],
            'complete' => $sheet['complete'],
            'can' => [
                'edit' => $user->can('editGrades', $assignment),
                'reopen' => $user->can('reopenGrades', $assignment),
            ],
        ];
    }

    /**
     * LM yang sudah ikut terkirim (tidak bisa diubah/dihapus).
     *
     * @param  list<array{id: int, include_in_mid: bool}>  $scopes
     * @return list<int>
     */
    private function lockedScopeIds(TeachingAssignment $assignment, array $scopes): array
    {
        $submitted = $this->entries->submittedTerms($assignment);
        $final = in_array(ReportTerm::Final, $submitted, true);
        $mid = in_array(ReportTerm::Mid, $submitted, true);

        return array_values(array_map(
            fn (array $s): int => $s['id'],
            array_filter($scopes, fn (array $s): bool => $final || ($mid && $s['include_in_mid'])),
        ));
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
            'summary' => 'ringkasan TP/lingkup materi',
            'kktp' => 'nilai batas ketercapaian',
            'learning_objective_id' => 'tujuan pembelajaran',
        ]);

        return [
            'summary' => trim((string) $data['summary']),
            'kktp' => (int) $data['kktp'],
            'include_in_mid' => (bool) $data['include_in_mid'],
            'learning_objective_id' => isset($data['learning_objective_id']) ? (int) $data['learning_objective_id'] : null,
        ];
    }

    /**
     * @return array<int, int|float|string|null>
     */
    private function scopeScores(Request $request): array
    {
        $data = $request->validate([
            'scores' => ['present', 'array', 'max:200'],
            'scores.*' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ], [], ['scores.*' => 'nilai']);

        /** @var array<int, int|float|string|null> */
        return $data['scores'];
    }

    /**
     * Ringkasan hasil unggah Excel sebagai toast; baris yang dilewati disebut (maks. 3).
     *
     * @param  array{saved: int, created: int, errors: list<string>}  $result
     */
    private function flashImport(array $result, string $what): void
    {
        $message = "{$result['saved']} {$what} dari Excel disimpan".($result['created'] > 0 ? ", {$result['created']} SUM baru dibuat" : '').'.';
        if ($result['errors'] !== []) {
            $message .= ' '.count($result['errors']).' baris dilewati: '.implode('; ', array_slice($result['errors'], 0, 3)).(count($result['errors']) > 3 ? '; …' : '');
        }
        Inertia::flash('toast', ['type' => $result['errors'] === [] ? 'success' : 'warning', 'message' => $message]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
