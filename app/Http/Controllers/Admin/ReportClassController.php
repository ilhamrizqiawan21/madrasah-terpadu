<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\ReportTerm;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Unit;
use App\Models\User;
use App\Services\Documents\PdfRenderer;
use App\Services\ReportGrades\HomeroomReportService;
use App\Services\ReportGrades\LedgerService;
use App\Services\ReportGrades\ReportCardBuilder;
use App\Services\ReportGrades\ReportPrintService;
use App\Support\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * E-Learning > Rapor Kelas (ADR-043, T-1804): wali kelas memantau kiriman nilai,
 * mengisi ketidakhadiran & catatan, lalu mengunci rapor rombel.
 */
class ReportClassController extends Controller
{
    public function __construct(
        private readonly HomeroomReportService $service,
        private readonly ReportPrintService $printing,
        private readonly ReportCardBuilder $builder,
        private readonly LedgerService $ledgers,
        private readonly PdfRenderer $pdf,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $context = SchoolContext::resolve($request->session());
        $yearId = $context['academicYearId'] ?? AcademicYear::query()->where('is_active', true)->value('id');
        $unitId = $context['unit'] !== null ? Unit::query()->where('code', $context['unit'])->value('id') : null;
        $term = ReportTerm::tryFrom($request->string('term')->toString()) ?? ReportTerm::Mid;

        $classrooms = Classroom::query()
            ->where('academic_year_id', $yearId)
            ->where('is_active', true)
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(! $user->can(Permission::GradesManage->value), fn (Builder $q) => $q->where('homeroom_teacher_id', $user->id))
            ->orderBy('grade')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'academic_year_id', 'name', 'grade', 'homeroom_teacher_id']);

        $classroom = $classrooms->firstWhere('id', $request->integer('classroom_id')) ?? $classrooms->first();
        $semester = $classroom?->academicYear()->first()?->semester;
        $lock = $classroom !== null ? $this->service->lockOf($classroom, $term) : null;

        return Inertia::render('admin/report-grades/homeroom', [
            'classrooms' => $classrooms->map(fn (Classroom $c): array => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'classroomId' => $classroom?->id,
            'term' => $term->value,
            'terms' => array_map(fn (ReportTerm $t): array => ['value' => $t->value, 'label' => $t->label($semester), 'code' => $t->code($semester)], ReportTerm::cases()),
            'subjects' => $classroom !== null ? $this->service->subjects($classroom, $term) : [],
            'rows' => $classroom !== null ? $this->service->rows($classroom, $term) : [],
            'range' => $classroom !== null ? array_map(fn ($d): string => $d->toDateString(), $this->service->attendanceRange($classroom, $term)) : null,
            'lock' => $lock === null ? null : ['locked_at' => $lock->locked_at->toIso8601String(), 'by' => $lock->locker->name],
            'printSettings' => $classroom !== null ? $this->builder->settings($classroom, $term) : null,
            'can' => [
                'edit' => $classroom !== null && $user->can('manageReport', $classroom),
                'unlock' => $classroom !== null && $user->can('unlockReport', $classroom),
                'settings' => $user->can(Permission::GradesManage->value),
            ],
        ]);
    }

    public function updateRecords(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('manageReport', $classroom);
        $count = ['required', 'integer', 'min:0', 'max:366'];
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'entries' => ['present', 'array', 'max:200'],
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.sick' => $count,
            'entries.*.permit' => $count,
            'entries.*.absent' => $count,
            'entries.*.note' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'entries.*.sick' => 'sakit',
            'entries.*.permit' => 'izin',
            'entries.*.absent' => 'alpa',
            'entries.*.note' => 'catatan wali kelas',
        ]);

        $saved = $this->service->saveRecords($this->user($request), $classroom, ReportTerm::from($data['term']), array_values(array_map(fn (array $e): array => [
            'student_id' => (int) $e['student_id'],
            'sick' => (int) $e['sick'],
            'permit' => (int) $e['permit'],
            'absent' => (int) $e['absent'],
            'note' => isset($e['note']) ? (string) $e['note'] : null,
        ], $data['entries'])));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Kehadiran dan catatan {$saved} siswa disimpan."]);

        return back();
    }

    public function lock(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('manageReport', $classroom);
        $data = $request->validate(['term' => ['required', Rule::enum(ReportTerm::class)]]);
        $this->service->lock($this->user($request), $classroom, ReportTerm::from($data['term']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rapor rombel dikunci.']);

        return back();
    }

    public function unlock(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('unlockReport', $classroom);
        $data = $request->validate(['term' => ['required', Rule::enum(ReportTerm::class)]]);
        $this->service->unlock($this->user($request), $classroom, ReportTerm::from($data['term']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kunci rapor rombel dibuka.']);

        return back();
    }

    /** PDF rapor format RDM untuk satu siswa (`student_id`) atau seluruh rombel. */
    public function print(Request $request, Classroom $classroom): HttpResponse
    {
        Gate::authorize('manageReport', $classroom);
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'student_id' => ['nullable', 'integer'],
        ]);
        $term = ReportTerm::from($data['term']);
        $studentId = isset($data['student_id']) ? (int) $data['student_id'] : null;

        if ($studentId !== null && ! $this->service->students($classroom)->contains('id', $studentId)) {
            abort(404);
        }

        $name = preg_replace('/[^A-Za-z0-9.-]+/', '_', "Rapor_{$term->value}_{$classroom->name}".($studentId !== null ? "_{$studentId}" : '_semua'));

        return $this->printing->render($classroom, $term, $studentId)->stream("{$name}.pdf");
    }

    /** Leger nilai rombel (T-1806): `format=pdf` (landscape) atau `format=excel`. */
    public function ledger(Request $request, Classroom $classroom): HttpResponse
    {
        Gate::authorize('manageReport', $classroom);
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'format' => ['required', Rule::in(['pdf', 'excel'])],
        ]);
        $ledger = $this->ledgers->build($classroom, ReportTerm::from($data['term']));
        $name = preg_replace('/[^A-Za-z0-9.-]+/', '_', "Leger_{$ledger['term_code']}_{$classroom->name}");

        if ($data['format'] === 'excel') {
            return response()->download($this->ledgers->excel($ledger), "{$name}.xlsx")->deleteFileAfterSend();
        }

        return $this->pdf->download("{$name}.pdf", 'pdf.report-ledger', $this->ledgers->pdfData($classroom, $ledger), 'a4', 'landscape', true, true);
    }

    public function updateSettings(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('unlockReport', $classroom);
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'title' => ['required', 'string', 'max:150'],
            'place' => ['nullable', 'string', 'max:60'],
            'printed_on' => ['nullable', 'date'],
            'paper' => ['required', Rule::in(['a4', 'f4'])],
            'show_parent_response' => ['required', 'boolean'],
        ], [], ['title' => 'judul rapor', 'place' => 'tempat', 'printed_on' => 'tanggal rapor', 'paper' => 'ukuran kertas']);

        $this->printing->saveSettings($this->user($request), $classroom, ReportTerm::from($data['term']), [
            'title' => mb_strtoupper(trim((string) $data['title'])),
            'place' => isset($data['place']) ? trim((string) $data['place']) : null,
            'printed_on' => $data['printed_on'] ?? null,
            'paper' => (string) $data['paper'],
            'show_parent_response' => (bool) $data['show_parent_response'],
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan cetak disimpan untuk semua rombel di unit ini.']);

        return back();
    }

    public function publish(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('manageReport', $classroom);
        $data = $request->validate(['term' => ['required', Rule::enum(ReportTerm::class)]]);
        $count = $this->printing->publish($this->user($request), $classroom, ReportTerm::from($data['term']));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Rapor {$count} siswa diterbitkan ke portal wali."]);

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
