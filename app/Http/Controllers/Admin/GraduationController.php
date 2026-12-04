<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\Semester;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\ExamResult;
use App\Models\Graduation;
use App\Models\PromotionDecision;
use App\Models\PromotionSubmission;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\GraduationService;
use App\Services\Documents\Letterhead;
use App\Services\Documents\PdfRenderer;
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
 * Akademik > Kelulusan & SKL: daftar siswa tahun ajaran aktif, status lulus, dan cetak SKL.
 */
class GraduationController extends Controller
{
    public function __construct(private readonly GraduationService $service) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        $year = AcademicYear::query()->where('is_active', true)->first();
        $unitId = $request->integer('unit') ?: null;
        $classroomId = $request->integer('classroom') ?: null;
        $search = trim($request->string('search')->toString());

        $base = $year === null ? null : Enrollment::query()
            ->with(['student:id,name,nis,unit_id', 'classroom:id,name,unit_id'])
            ->where('academic_year_id', $year->id)
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('classroom', fn (Builder $c) => $c->where('unit_id', $unitId)))
            ->when($classroomId !== null, fn (Builder $q) => $q->where('classroom_id', $classroomId))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $s) => $s->whereLike('students.name', "%{$search}%")->orWhereLike('students.nis', "%{$search}%")))
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->whereNull('students.deleted_at')
            ->orderBy('students.name')->orderBy('enrollments.id')
            ->select('enrollments.*');

        if ($base !== null) {
            $export = TableExport::respond(
                $request,
                'Daftar Kelulusan',
                'Tahun ajaran '.$year->name,
                ['No', 'NIS', 'Nama siswa', 'Rombel', 'Status', 'Nomor SKL'],
                function () use ($base, $year): array {
                    $all = (clone $base)->get();
                    $grads = Graduation::query()->where('academic_year_id', $year->id)->whereIn('student_id', $all->pluck('student_id'))->get()->keyBy('student_id');

                    return TableExport::numbered($all->map(fn (Enrollment $e): array => [
                        $e->student->nis, $e->student->name, $e->classroom->name,
                        match ($grads->get($e->student_id)?->status) {
                            Graduation::PASSED => 'Lulus', Graduation::FAILED => 'Tidak lulus', default => 'Belum ditetapkan'
                        },
                        $grads->get($e->student_id)?->letter_number,
                    ]));
                },
                'portrait',
            );
            if ($export !== null) {
                return $export;
            }
        }

        $paginator = $base === null ? null : (clone $base)->paginate(50)->withQueryString();

        $enrollments = $paginator === null ? [] : $paginator->items();
        $studentIds = array_map(fn (Enrollment $e): int => $e->student_id, $enrollments);
        $graduations = $year === null ? collect() : Graduation::query()->where('academic_year_id', $year->id)
            ->whereIn('student_id', $studentIds)->get()->keyBy('student_id');
        // U-15: siswa yang keputusannya sudah diajukan wali kelas tidak bisa diubah admin langsung.
        $lockedIds = $year === null ? [] : PromotionDecision::query()
            ->where('academic_year_id', $year->id)
            ->whereIn('student_id', $studentIds)
            ->whereIn('classroom_id', PromotionSubmission::query()->whereNotNull('submitted_at')->select('classroom_id'))
            ->pluck('student_id')->flip()->all();
        $averages = $year === null ? collect() : ExamResult::query()
            ->join('exam_sessions', 'exam_sessions.id', '=', 'exam_results.exam_session_id')
            ->whereIn('exam_sessions.student_id', $studentIds)
            ->whereNotNull('exam_results.score')
            ->whereBetween('exam_results.computed_at', [$year->starts_on->startOfDay(), $year->ends_on->endOfDay()])
            ->groupBy('exam_sessions.student_id')
            ->selectRaw('exam_sessions.student_id as student_id, avg(exam_results.score) as average')
            ->pluck('average', 'student_id');

        $classrooms = $year === null ? collect() : Classroom::query()->where('academic_year_id', $year->id)
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderBy('unit_id')->orderBy('grade')->orderBy('name')->get(['id', 'name']);

        $isEvenSemester = $year?->semester === Semester::Genap;

        return Inertia::render('admin/academic/graduations', [
            'isEvenSemester' => $isEvenSemester,
            'activeSemesterLabel' => $year?->semester->label(),
            'yearLabel' => $year?->label(),
            'canManage' => $this->actor($request)->can(Permission::StudentsManage->value),
            'rows' => [
                'data' => array_values(array_map(function (Enrollment $e) use ($graduations, $averages, $lockedIds): array {
                    $g = $graduations->get($e->student_id);
                    $avg = $averages->get($e->student_id);

                    return [
                        'id' => $e->student_id, 'nis' => $e->student->nis, 'name' => $e->student->name,
                        'classroom' => $e->classroom->name,
                        'average' => $avg === null ? null : round((float) $avg, 2),
                        'status' => $g?->status, 'letter_number' => $g?->letter_number,
                        'decided_by_homeroom' => isset($lockedIds[$e->student_id]),
                    ];
                }, $enrollments)),
                'meta' => [
                    'current_page' => $paginator?->currentPage() ?? 1, 'last_page' => $paginator?->lastPage() ?? 1,
                    'per_page' => $paginator?->perPage() ?? 50, 'total' => $paginator?->total() ?? 0,
                    'from' => $paginator?->firstItem(), 'to' => $paginator?->lastItem(),
                ],
            ],
            'filters' => ['search' => $search, 'unit' => $unitId, 'classroom' => $classroomId],
            'unitOptions' => array_values(Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'name'])
                ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->all()),
            'classroomOptions' => array_values($classrooms->map(fn (Classroom $c): array => ['value' => (string) $c->id, 'label' => $c->name])->all()),
        ]);
    }

    public function decide(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in([Graduation::PASSED, Graduation::FAILED])]]);
        $year = AcademicYear::query()->where('is_active', true)->firstOrFail();
        abort_if($year->semester !== Semester::Genap, 422, 'Penetapan kelulusan hanya aktif saat tahun ajaran aktif bersemester Genap.');
        abort_unless(Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->exists(), 404);
        $locked = PromotionDecision::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)
            ->whereIn('classroom_id', PromotionSubmission::query()->whereNotNull('submitted_at')->select('classroom_id'))->exists();
        abort_if($locked, 422, 'Kelulusan siswa ini sudah diputuskan wali kelas. Buka kembali pengajuan rombelnya bila perlu diubah.');

        $this->service->decide($student, $year, (string) $data['status'], $this->actor($request));

        $label = $data['status'] === Graduation::PASSED ? 'Lulus' : 'Tidak Lulus';
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$student->name} ditetapkan {$label}."]);

        return back();
    }

    public function letter(Student $student): HttpResponse
    {
        $year = AcademicYear::query()->where('is_active', true)->firstOrFail();
        $graduation = Graduation::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)
            ->where('status', Graduation::PASSED)->firstOrFail();
        $student->load(['unit.head:id,name', 'enrollments' => fn ($q) => $q->where('academic_year_id', $year->id)->with('classroom:id,name')]);

        $classroom = $student->enrollments->first()?->classroom->name;

        // SKL resmi berkop (Pengaturan > Kop Surat), ditandatangani kepala unit siswa.
        return app(PdfRenderer::class)->download('skl-'.Str::slug($student->name).'.pdf', 'pdf.graduation-letter', [
            'kop' => app(Letterhead::class)->forUnit($student->unit),
            'title' => 'SKL '.$student->name,
            'number' => $graduation->letter_number,
            'yearName' => $year->name,
            'date' => $graduation->decided_at->timezone('Asia/Makassar')->translatedFormat('j F Y'),
            'student' => [
                'name' => $student->name,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'birth' => trim(($student->birth_place ?? '').', '.($student->birth_date?->translatedFormat('j F Y') ?? ''), ', '),
                'classroom' => $classroom,
            ],
        ], inline: true, pageNumbers: false);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
