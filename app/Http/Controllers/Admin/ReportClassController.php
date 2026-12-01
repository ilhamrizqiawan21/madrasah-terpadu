<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ReportTerm;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ReportCard;
use App\Models\User;
use App\Services\Documents\PdfRenderer;
use App\Services\ReportGrades\GradeImportService;
use App\Services\ReportGrades\HomeroomReportService;
use App\Services\ReportGrades\LedgerService;
use App\Services\ReportGrades\ReportContext;
use App\Services\ReportGrades\ReportPrintService;
use App\Support\AppTimezone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * E-Learning > Rapor untuk wali kelas, operator, dan kepala (ADR-043, alur rapor-sts):
 * Kehadiran & Catatan → Status Nilai (kunci) → Cetak Rapor & Leger → terbitkan ke wali murid.
 * Wali kelas hanya rombelnya; operator (`grades.manage`) semua rombel; kepala (`grades.monitor`) hanya lihat.
 */
class ReportClassController extends Controller
{
    public function __construct(
        private readonly HomeroomReportService $service,
        private readonly ReportPrintService $printing,
        private readonly LedgerService $ledgers,
        private readonly PdfRenderer $pdf,
    ) {}

    /** Kehadiran & Catatan Wali Kelas (rapor-sts layar 13). */
    public function records(Request $request): Response
    {
        $user = $this->user($request);
        $context = ReportContext::from($request);
        $classrooms = $context->classrooms($user)->filter(fn (Classroom $c): bool => $user->can('manageReport', $c))->values();
        $classroom = $this->pick($request, $classrooms);

        return Inertia::render('admin/report-classes/records', [
            ...$this->shared($context, $classrooms, $classroom),
            'rows' => $classroom !== null ? $this->service->rows($classroom, $context->term) : [],
            'range' => $classroom !== null ? array_map(fn ($d): string => $d->toDateString(), $this->service->attendanceRange($classroom, $context->term)) : null,
            'locked' => $classroom !== null && $this->service->lockOf($classroom, $context->term) !== null,
        ]);
    }

    /** Status Nilai (rapor-sts layar 06): progres, status kirim tiap mapel, kunci kelas. */
    public function status(Request $request): Response
    {
        $user = $this->user($request);
        $context = ReportContext::from($request);
        $classrooms = $context->classrooms($user);
        $classroom = $this->pick($request, $classrooms);
        $lock = $classroom !== null ? $this->service->lockOf($classroom, $context->term) : null;

        return Inertia::render('admin/report-classes/status', [
            ...$this->shared($context, $classrooms, $classroom),
            'status' => $classroom !== null ? $this->service->status($classroom, $context->term) : ['rows' => [], 'progress' => ['summative' => 0, 'test' => 0, 'submitted' => 0]],
            'lock' => $lock === null ? null : ['locked_at' => $lock->locked_at->toIso8601String(), 'by' => $lock->locker->name],
            'can' => [
                'manage' => $classroom !== null && $user->can('manageReport', $classroom),
                'unlock' => $classroom !== null && $user->can('unlockReport', $classroom),
            ],
        ]);
    }

    /** Cetak Rapor (rapor-sts layar 07): daftar siswa, rapor per siswa/semua, leger, terbitkan. */
    public function print(Request $request): Response
    {
        $user = $this->user($request);
        $context = ReportContext::from($request);
        $classrooms = $context->classrooms($user);
        $classroom = $this->pick($request, $classrooms);
        $year = $classroom?->academicYear()->first();
        $published = $classroom !== null && $year !== null
            ? ReportCard::query()
                ->where('academic_year_id', $year->id)
                ->where('semester', ReportPrintService::semesterKey($context->term, $year->semester))
                ->whereNotNull('published_at')
                ->pluck('published_at', 'student_id')
            : collect();
        $tz = AppTimezone::name();

        return Inertia::render('admin/report-classes/print', [
            ...$this->shared($context, $classrooms, $classroom),
            'students' => $classroom !== null ? array_values($this->service->students($classroom)->map(fn ($s): array => [
                'id' => $s->id,
                'nis' => $s->nis,
                'nisn' => $s->nisn,
                'name' => $s->name,
                'published_at' => $published->get($s->id)?->setTimezone($tz)->toIso8601String(),
            ])->all()) : [],
            'locked' => $classroom !== null && $this->service->lockOf($classroom, $context->term) !== null,
            'can' => ['publish' => $classroom !== null && $user->can('manageReport', $classroom)],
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
            'entries.*.note' => ['nullable', 'string', 'max:500'],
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

    public function recordsTemplate(Request $request, Classroom $classroom, GradeImportService $import): BinaryFileResponse
    {
        Gate::authorize('manageReport', $classroom);
        $term = ReportTerm::tryFrom($request->string('term')->toString()) ?? ReportTerm::Mid;
        $name = preg_replace('/[^A-Za-z0-9.-]+/', '_', "Template_Kehadiran_{$term->value}_{$classroom->name}");

        return response()->download($import->recordsTemplate($classroom, $term), "{$name}.xlsx")->deleteFileAfterSend();
    }

    public function recordsImport(Request $request, Classroom $classroom, GradeImportService $import): RedirectResponse
    {
        Gate::authorize('manageReport', $classroom);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:2048'],
            'term' => ['required', Rule::enum(ReportTerm::class)],
        ], [], ['file' => 'berkas Excel']);
        $result = $import->importRecords($this->user($request), $classroom, ReportTerm::from($data['term']), $request->file('file')->getRealPath());
        $message = "Kehadiran & catatan {$result['saved']} siswa dari Excel disimpan.";
        if ($result['errors'] !== []) {
            $message .= ' '.count($result['errors']).' baris dilewati: '.implode('; ', array_slice($result['errors'], 0, 3));
        }
        Inertia::flash('toast', ['type' => $result['errors'] === [] ? 'success' : 'warning', 'message' => $message]);

        return back();
    }

    /** Isi catatan massal: hanya siswa yang catatannya masih kosong (FR-WAL-03). */
    public function batchNote(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('manageReport', $classroom);
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'note' => ['required', 'string', 'max:500'],
        ], [], ['note' => 'catatan']);

        $count = $this->service->fillEmptyNotes($this->user($request), $classroom, ReportTerm::from($data['term']), (string) $data['note']);
        Inertia::flash('toast', ['type' => 'success', 'message' => $count === 0 ? 'Semua siswa sudah punya catatan.' : "Catatan diisi untuk {$count} siswa yang masih kosong."]);

        return back();
    }

    public function lock(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('manageReport', $classroom);
        $data = $request->validate(['term' => ['required', Rule::enum(ReportTerm::class)]]);
        $this->service->lock($this->user($request), $classroom, ReportTerm::from($data['term']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Nilai kelas dikunci. Rapor siap dicetak.']);

        return back();
    }

    public function unlock(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('unlockReport', $classroom);
        $data = $request->validate(['term' => ['required', Rule::enum(ReportTerm::class)]]);
        $this->service->unlock($this->user($request), $classroom, ReportTerm::from($data['term']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kunci nilai kelas dibuka.']);

        return back();
    }

    /** PDF rapor format RDM untuk satu siswa (`student_id`) atau seluruh rombel. */
    public function pdf(Request $request, Classroom $classroom): HttpResponse
    {
        Gate::authorize('viewReport', $classroom);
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

    /** Sampul atau Identitas Peserta Didik (`jenis=sampul|identitas`) untuk satu siswa atau seluruh rombel. */
    public function identity(Request $request, Classroom $classroom): HttpResponse
    {
        Gate::authorize('viewReport', $classroom);
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'jenis' => ['required', Rule::in(['sampul', 'identitas'])],
            'student_id' => ['nullable', 'integer'],
        ]);
        $studentId = isset($data['student_id']) ? (int) $data['student_id'] : null;
        if ($studentId !== null && ! $this->service->students($classroom)->contains('id', $studentId)) {
            abort(404);
        }
        $name = preg_replace('/[^A-Za-z0-9.-]+/', '_', ucfirst($data['jenis'])."_{$classroom->name}".($studentId !== null ? "_{$studentId}" : '_semua'));

        return $this->printing->renderIdentity($classroom, ReportTerm::from($data['term']), $data['jenis'] === 'sampul' ? 'cover' : 'identity', $studentId)->stream("{$name}.pdf");
    }

    /** Leger nilai rombel (T-1806): `format=pdf` (landscape) atau `format=excel`. */
    public function ledger(Request $request, Classroom $classroom): HttpResponse
    {
        Gate::authorize('viewReport', $classroom);
        $data = $request->validate([
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'format' => ['required', Rule::in(['pdf', 'excel'])],
            'mode' => ['nullable', Rule::in(LedgerService::MODES)],
        ]);
        $ledger = $this->ledgers->build($classroom, ReportTerm::from($data['term']), $data['mode'] ?? 'report');
        $name = preg_replace('/[^A-Za-z0-9.-]+/', '_', "Leger_{$ledger['term_code']}_{$classroom->name}");

        if ($data['format'] === 'excel') {
            return response()->download($this->ledgers->excel($ledger), "{$name}.xlsx")->deleteFileAfterSend();
        }

        return $this->pdf->download("{$name}.pdf", 'pdf.report-ledger', $this->ledgers->pdfData($classroom, $ledger), 'a4', 'landscape', true, true);
    }

    public function publish(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('manageReport', $classroom);
        $data = $request->validate(['term' => ['required', Rule::enum(ReportTerm::class)]]);
        $count = $this->printing->publish($this->user($request), $classroom, ReportTerm::from($data['term']));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Rapor {$count} siswa diterbitkan ke portal wali murid."]);

        return back();
    }

    /**
     * @param  Collection<int, Classroom>  $classrooms
     */
    private function pick(Request $request, Collection $classrooms): ?Classroom
    {
        return $classrooms->firstWhere('id', $request->integer('classroom_id')) ?? $classrooms->first();
    }

    /**
     * Pemilih tingkat/kelas dan jenis rapor yang sama di semua halaman.
     *
     * @param  Collection<int, Classroom>  $classrooms
     * @return array<string, mixed>
     */
    private function shared(ReportContext $context, Collection $classrooms, ?Classroom $classroom): array
    {
        return [
            'classrooms' => array_values($classrooms->map(fn (Classroom $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'grade' => $c->grade,
                'homeroom' => $c->homeroomTeacher?->name,
            ])->all()),
            'classroom' => $classroom === null ? null : [
                'id' => $classroom->id,
                'name' => $classroom->name,
                'grade' => $classroom->grade,
                'homeroom' => $classroom->homeroomTeacher?->name,
            ],
            'term' => $context->term->value,
            'terms' => $context->terms(),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
