<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\CounselingSession;
use App\Models\DisciplineFollowup;
use App\Models\Enrollment;
use App\Models\GuardianSummons;
use App\Models\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Behavior\CounselingArchiveService;
use App\Services\Counseling\GuardianSummonsService;
use App\Services\Documents\Letterhead;
use App\Services\Documents\PdfRenderer;
use App\Support\AcademicYearFilter;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Catatan Konseling BK (rahasia: BK mengelola, kepala unit melihat) + Surat Panggilan Orang Tua.
 */
class CounselingController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly GuardianSummonsService $summonses,
        private readonly CounselingArchiveService $archives,
    ) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        [$year, $yearOptions] = AcademicYearFilter::resolve($request);
        $archived = $request->boolean('arsip');
        $scope = $this->studentScope($this->actor($request), $year);
        $search = trim($request->string('search')->toString());
        $classroomId = $request->integer('classroom') ?: null;
        $category = $request->string('category')->toString();
        $status = $request->string('status')->toString();
        $tab = $request->string('tab')->toString() === 'surat' ? 'surat' : 'konseling';

        $query = CounselingSession::query()
            ->with(['student:id,nis,name', 'counselor:id,name', 'archiver:id,name'])
            ->when($archived, fn (Builder $q) => $q->onlyTrashed())
            ->when($scope !== null, fn (Builder $q) => $q->whereIn('student_id', $scope))
            ->when($year !== null, fn (Builder $q) => $q->where('academic_year_id', $year->id))
            ->when($search !== '', fn (Builder $q) => $q->whereHas('student', fn (Builder $s) => $s->whereLike('name', "%{$search}%")->orWhereLike('nis', "%{$search}%")))
            ->when($classroomId !== null && $year !== null, fn (Builder $q) => $q->whereIn('student_id', Enrollment::query()->where('classroom_id', $classroomId)->where('academic_year_id', $year->id)->select('student_id')))
            ->when(array_key_exists($category, CounselingSession::CATEGORIES), fn (Builder $q) => $q->where('category', $category))
            ->when(in_array($status, ['open', 'closed'], true), fn (Builder $q) => $q->where('status', $status))
            ->orderByDesc('session_date')
            ->orderByDesc('id');

        $classOf = fn (array $studentIds) => $year === null ? collect() : Enrollment::query()->with('classroom:id,name')
            ->where('academic_year_id', $year->id)->whereIn('student_id', $studentIds)->get()
            ->mapWithKeys(fn (Enrollment $e): array => [$e->student_id => $e->classroom->name]);

        if ($tab === 'konseling') {
            $export = TableExport::respond(
                $request,
                'Rekap Catatan Konseling',
                'Tahun ajaran '.($year->name ?? '-').' · RAHASIA',
                ['No', 'Tanggal', 'NIS', 'Siswa', 'Rombel', 'Jenis', 'Bidang', 'Masalah', 'Tindakan', 'Tindak lanjut', 'Status', 'Konselor'],
                function () use ($query, $classOf): array {
                    $all = (clone $query)->get();
                    $classes = $classOf($all->pluck('student_id')->all());

                    return TableExport::numbered($all->map(fn (CounselingSession $c): array => [
                        $c->session_date->format('d/m/Y'), $c->student->nis, $c->student->name, $classes->get($c->student_id),
                        CounselingSession::KINDS[$c->kind] ?? $c->kind, CounselingSession::CATEGORIES[$c->category] ?? $c->category,
                        $c->problem, $c->action, $c->follow_up, $c->status === 'open' ? 'Berlanjut' : 'Selesai', $c->counselor->name,
                    ]));
                },
            );
            if ($export !== null) {
                return $export;
            }
        }

        $sessions = (clone $query)->paginate(25)->withQueryString();
        $classes = $classOf($sessions->getCollection()->pluck('student_id')->all());

        $summons = GuardianSummons::query()
            ->with(['student:id,nis,name', 'issuer:id,name'])
            ->when($scope !== null, fn (Builder $q) => $q->whereIn('student_id', $scope))
            ->when($search !== '', fn (Builder $q) => $q->whereHas('student', fn (Builder $s) => $s->whereLike('name', "%{$search}%")->orWhereLike('nis', "%{$search}%")))
            ->orderByDesc('meeting_at')
            ->limit(100)
            ->get();

        $openFollowups = DisciplineFollowup::query()
            ->with(['student:id,nis,name', 'threshold:id,action_name,points'])
            ->when($scope !== null, fn (Builder $q) => $q->whereIn('student_id', $scope))
            ->where('status', 'open')
            ->orderByDesc('triggered_at')
            ->get();

        return Inertia::render('admin/behavior/counseling', [
            'tab' => $tab,
            'canManage' => $this->actor($request)->can(Permission::CounselingManage->value),
            'sessions' => [
                'data' => $sessions->getCollection()->map(fn (CounselingSession $c): array => [
                    'id' => $c->id,
                    'student_id' => $c->student_id,
                    'student_name' => $c->student->name,
                    'student_nis' => $c->student->nis,
                    'classroom' => $classes->get($c->student_id),
                    'session_date' => $c->session_date->toDateString(),
                    'kind' => $c->kind,
                    'category' => $c->category,
                    'problem' => $c->problem,
                    'action' => $c->action,
                    'follow_up' => $c->follow_up,
                    'follow_up_on' => $c->follow_up_on?->toDateString(),
                    'status' => $c->status,
                    'counselor' => $c->counselor->name,
                    'archived_at' => $c->archived_at?->toIso8601String(),
                    'archived_by' => $c->archiver?->name,
                    'archive_reason' => $c->archive_reason,
                ])->values()->all(),
                'meta' => [
                    'current_page' => $sessions->currentPage(), 'last_page' => $sessions->lastPage(), 'per_page' => $sessions->perPage(),
                    'total' => $sessions->total(), 'from' => $sessions->firstItem(), 'to' => $sessions->lastItem(),
                ],
            ],
            'summons' => $summons->map(fn (GuardianSummons $s): array => [
                'id' => $s->id,
                'letter_number' => $s->letter_number,
                'student_name' => $s->student->name,
                'student_nis' => $s->student->nis,
                'subject' => $s->subject,
                'meeting_at' => $s->meeting_at->setTimezone('Asia/Makassar')->toIso8601String(),
                'place' => $s->place,
                'issuer' => $s->issuer->name,
                'pdf_url' => route('admin.counseling.summons.pdf', $s->id, absolute: false),
            ])->values()->all(),
            'followups' => $openFollowups->map(fn (DisciplineFollowup $f): array => [
                'id' => $f->id,
                'student_id' => $f->student_id,
                'label' => "{$f->student->name} — {$f->threshold->action_name} ({$f->threshold->points} poin)",
            ])->values()->all(),
            'students' => $this->studentOptions($year),
            'classrooms' => $year === null ? [] : Classroom::query()->where('academic_year_id', $year->id)->where('is_active', true)
                ->orderBy('grade')->orderBy('name')->get(['id', 'name'])->map(fn (Classroom $c): array => ['value' => (string) $c->id, 'label' => $c->name])->all(),
            'kinds' => $this->options(CounselingSession::KINDS),
            'categories' => $this->options(CounselingSession::CATEGORIES),
            'filters' => ['search' => $search, 'classroom' => $classroomId, 'category' => $category ?: null, 'status' => $status ?: null, 'year' => $request->integer('year') ?: null, 'arsip' => $archived],
            'years' => $yearOptions,
            'summary' => [
                'total' => (clone $query)->count(),
                'open' => (clone $query)->where('status', 'open')->count(),
                'followups' => $openFollowups->count(),
                'summons' => $summons->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $year = AcademicYear::query()->where('is_active', true)->firstOrFail();
        $data = $this->validated($request);
        $session = CounselingSession::query()->create([...$data, 'academic_year_id' => $year->id, 'counselor_id' => $this->actor($request)->id]);
        $this->audit->record('counseling.created', $session, null, ['student_id' => $session->student_id], $this->actor($request)->id);

        return $this->done('Catatan konseling disimpan.');
    }

    public function update(Request $request, CounselingSession $session): RedirectResponse
    {
        $session->update($this->validated($request));
        $this->audit->record('counseling.updated', $session, null, ['student_id' => $session->student_id], $this->actor($request)->id);

        return $this->done('Catatan konseling diperbarui.');
    }

    public function destroy(Request $request, CounselingSession $session): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan']);
        $this->archives->archive($this->actor($request), $session, (string) $data['reason']);

        return $this->done('Catatan konseling diarsipkan. Data tetap tersimpan di arsip.');
    }

    /** Kembalikan catatan konseling dari arsip (ADR-061). */
    public function restore(Request $request, int $session): RedirectResponse
    {
        $actor = $this->actor($request);
        $model = CounselingSession::onlyTrashed()->findOrFail($session);
        $scope = $this->studentScope($actor, AcademicYear::query()->where('is_active', true)->first());
        abort_if($scope !== null && ! in_array($model->student_id, $scope, true), 403);
        $this->archives->restore($actor, $model);

        return $this->done('Catatan konseling dikembalikan dari arsip.');
    }

    /** Terbitkan surat panggilan; nomor urut per tahun: 001/BK/<UNIT>/<tahun>. */
    public function storeSummons(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')],
            'discipline_followup_id' => ['nullable', 'integer', Rule::exists('discipline_followups', 'id')],
            'subject' => ['required', 'string', 'max:200'],
            'meeting_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'meeting_time' => ['required', 'date_format:H:i'],
            'place' => ['required', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['student_id' => 'siswa', 'subject' => 'perihal', 'meeting_date' => 'tanggal pertemuan', 'meeting_time' => 'jam', 'place' => 'tempat']);

        $student = Student::query()->with('unit:id,code')->findOrFail((int) $data['student_id']);
        $summons = $this->summonses->issue($student, $data, $this->actor($request)->id);
        $this->audit->record('guardian_summons.issued', $summons, null, ['letter_number' => $summons->letter_number], $this->actor($request)->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Surat panggilan {$summons->letter_number} dibuat."]);

        return to_route('admin.counseling.index', ['tab' => 'surat']);
    }

    public function summonsPdf(Request $request, GuardianSummons $summons, Letterhead $letterhead, PdfRenderer $pdf): HttpResponse
    {
        $scope = $this->studentScope($this->actor($request), AcademicYear::query()->where('is_active', true)->first());
        abort_unless($scope === null || in_array($summons->student_id, $scope, true), 403);

        $summons->load(['student.unit', 'student.guardians', 'issuer:id,name']);
        $year = AcademicYear::query()->where('is_active', true)->first();
        $classroom = $year === null ? null : Enrollment::query()->with('classroom:id,name')
            ->where('student_id', $summons->student_id)->where('academic_year_id', $year->id)->first()?->classroom->name;
        $guardian = $summons->student->guardians->first();

        return $pdf->download('surat-panggilan-'.Str::slug($summons->letter_number).'.pdf', 'pdf.guardian-summons', [
            'kop' => $letterhead->forUnit($summons->student->unit),
            'title' => 'Surat Panggilan '.$summons->letter_number,
            'summons' => $summons,
            'classroom' => $classroom,
            'guardianName' => $guardian?->name,
            'meeting' => $summons->meeting_at->setTimezone('Asia/Makassar'),
        ], inline: true, pageNumbers: false);
    }

    /**
     * Siswa yang boleh dilihat: null = semua (BK & kepala); wali kelas = siswa rombel perwaliannya.
     *
     * @return list<int>|null
     */
    private function studentScope(User $user, ?AcademicYear $year): ?array
    {
        if ($user->canAny([Permission::CounselingManage->value, Permission::CounselingView->value])) {
            return null;
        }
        $classroomIds = $year === null ? [] : Classroom::query()->where('homeroom_teacher_id', $user->id)->where('academic_year_id', $year->id)->pluck('id')->all();
        abort_if($classroomIds === [], 403, 'Catatan konseling hanya untuk BK, kepala, dan wali kelas.');

        return array_values(Enrollment::query()->whereIn('classroom_id', $classroomIds)->where('academic_year_id', $year->id)
            ->pluck('student_id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * @return array{student_id: int, session_date: string, kind: string, category: string, problem: string, action: string, follow_up: string|null, follow_up_on: string|null, status: string}
     */
    private function validated(Request $request): array
    {
        /** @var array{student_id: int, session_date: string, kind: string, category: string, problem: string, action: string, follow_up: string|null, follow_up_on: string|null, status: string} */
        return $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')],
            'session_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'kind' => ['required', Rule::in(array_keys(CounselingSession::KINDS))],
            'category' => ['required', Rule::in(array_keys(CounselingSession::CATEGORIES))],
            'problem' => ['required', 'string', 'max:1000'],
            'action' => ['required', 'string', 'max:1000'],
            'follow_up' => ['nullable', 'string', 'max:500'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['open', 'closed'])],
        ], [], [
            'student_id' => 'siswa', 'session_date' => 'tanggal', 'kind' => 'jenis layanan', 'category' => 'bidang',
            'problem' => 'masalah', 'action' => 'tindakan', 'follow_up' => 'rencana tindak lanjut', 'follow_up_on' => 'tanggal tindak lanjut',
        ]);
    }

    /**
     * @return list<array{value: string, label: string, classroom_id: int}>
     */
    private function studentOptions(?AcademicYear $year): array
    {
        if ($year === null) {
            return [];
        }

        return array_values(Enrollment::query()
            ->with(['student:id,nis,name,status', 'classroom:id,name'])
            ->where('academic_year_id', $year->id)
            ->activeStudents()
            ->get()
            ->sortBy(fn (Enrollment $e): string => $e->student->name)
            ->map(fn (Enrollment $e): array => ['value' => (string) $e->student_id, 'label' => "{$e->student->name} · {$e->classroom->name} · {$e->student->nis}", 'classroom_id' => $e->classroom_id])
            ->all());
    }

    /**
     * @param  array<string, string>  $map
     * @return list<array{value: string, label: string}>
     */
    private function options(array $map): array
    {
        return array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys($map), $map);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
