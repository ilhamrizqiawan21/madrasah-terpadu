<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\Permission;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\LessonPeriod;
use App\Models\Subject;
use App\Models\SubjectAttendance;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\SubjectAttendanceService;
use App\Support\AppTimezone;
use App\Support\ClassroomScope;
use App\Support\SchoolContext;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Absensi > Absensi per Mapel.
 */
class SubjectAttendanceController extends Controller
{
    public function __construct(private readonly SubjectAttendanceService $service) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $context = SchoolContext::resolve($request->session());
        $unitId = $context['unit'] !== null
            ? Unit::query()->where('code', $context['unit'])->value('id')
            : null;
        $yearId = $context['academicYearId'];

        $classrooms = Classroom::query()
            ->with('unit:id,code')
            ->where('is_active', true)
            ->when(is_int($unitId), fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(is_int($yearId), fn (Builder $q) => $q->where('academic_year_id', $yearId))
            ->when(($scope = ClassroomScope::classroomIds($user, is_int($yearId) ? $yearId : null)) !== null, fn (Builder $q) => $q->whereIn('id', $scope))
            ->orderBy('grade')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'name', 'grade']);

        $classroomId = $request->integer('classroom_id');
        $selectedClassroom = $classrooms->firstWhere('id', $classroomId) ?? $classrooms->first();

        $subjects = Subject::query()
            ->where('is_active', true)
            ->when($selectedClassroom !== null, fn (Builder $q) => $q->where('unit_id', $selectedClassroom->unit_id))
            ->when($selectedClassroom === null && is_int($unitId), fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderBy('name')
            ->get(['id', 'unit_id', 'code', 'name']);

        $subjectId = $request->integer('subject_id');
        $selectedSubject = $subjects->firstWhere('id', $subjectId) ?? $subjects->first();

        $date = $request->string('date')->trim()->toString();
        if ($date === '') {
            $date = now(AppTimezone::name())->toDateString();
        }

        $lessonPeriods = $selectedClassroom !== null
            ? LessonPeriod::query()
                ->where('unit_id', $selectedClassroom->unit_id)
                ->where('is_break', false)
                ->orderBy('sort_order')
                ->get(['id', 'name', 'starts_at', 'ends_at'])
                ->map(fn (LessonPeriod $p): array => [
                    'id' => $p->id,
                    'label' => "{$p->name} (".substr($p->starts_at, 0, 5).'–'.substr($p->ends_at, 0, 5).')',
                ])
                ->values()
                ->all()
            : [];

        $existing = ($selectedClassroom !== null && $selectedSubject !== null)
            ? SubjectAttendance::query()
                ->where('classroom_id', $selectedClassroom->id)
                ->where('subject_id', $selectedSubject->id)
                ->whereDate('attendance_date', $date)
                ->get()
                ->keyBy('student_id')
            : collect();

        $rows = $selectedClassroom !== null
            ? Enrollment::query()
                ->with('student:id,nis,name,status')
                ->where('classroom_id', $selectedClassroom->id)
                ->whereHas('student', fn (Builder $q) => $q->where('status', StudentStatus::Active->value))
                ->get()
                ->sortBy(fn (Enrollment $e): string => $e->student->name)
                ->values()
                ->map(function (Enrollment $e) use ($existing): array {
                    /** @var SubjectAttendance|null $rec */
                    $rec = $existing->get($e->student_id);

                    return [
                        'student_id' => $e->student_id,
                        'nis' => $e->student->nis,
                        'name' => $e->student->name,
                        'status' => $rec !== null ? $rec->status->value : AttendanceStatus::Present->value,
                        'notes' => $rec !== null ? ($rec->notes ?? '') : '',
                        'lesson_period_id' => $rec?->lesson_period_id,
                        'recorded' => $rec !== null,
                    ];
                })
                ->all()
            : [];

        if ($selectedClassroom !== null && $selectedSubject !== null) {
            $monthStart = CarbonImmutable::parse($date)->startOfMonth();
            $export = TableExport::respond(
                $request,
                'Rekap Absensi per Mata Pelajaran',
                "Rombel {$selectedClassroom->name} · {$selectedSubject->name} · ".$monthStart->locale('id')->translatedFormat('F Y'),
                ['No', 'NIS', 'Nama siswa', 'Hadir', 'Terlambat', 'Sakit', 'Izin', 'Alpa', 'Pertemuan', '% hadir'],
                function () use ($rows, $selectedClassroom, $selectedSubject, $monthStart): array {
                    $counts = SubjectAttendance::query()
                        ->where('classroom_id', $selectedClassroom->id)
                        ->where('subject_id', $selectedSubject->id)
                        ->whereBetween('attendance_date', [$monthStart->toDateString(), $monthStart->endOfMonth()->toDateString()])
                        ->get(['student_id', 'status'])
                        ->groupBy('student_id');

                    return TableExport::numbered(array_map(function (array $r) use ($counts): array {
                        $c = $counts->get($r['student_id'], collect())->countBy(fn (SubjectAttendance $a): string => $a->status->value);
                        $total = $c->sum();
                        $present = (int) ($c['present'] ?? 0) + (int) ($c['late'] ?? 0);

                        return [$r['nis'], $r['name'], (int) ($c['present'] ?? 0), (int) ($c['late'] ?? 0), (int) ($c['sick'] ?? 0), (int) ($c['excused'] ?? 0), (int) ($c['absent'] ?? 0), $total, $total > 0 ? round($present / $total * 100).'%' : '-'];
                    }, $rows));
                },
            );
            if ($export !== null) {
                return $export;
            }
        }

        /** @var SubjectAttendance|null $firstExisting */
        $firstExisting = $existing->first();

        return Inertia::render('admin/attendance/subject', [
            'rows' => $rows,
            'classrooms' => $classrooms->map(fn (Classroom $c): array => [
                'id' => $c->id,
                'label' => "{$c->name} ({$c->unit->code})",
            ])->values()->all(),
            'subjects' => $subjects->map(fn (Subject $s): array => [
                'id' => $s->id,
                'label' => "{$s->name} ({$s->code})",
            ])->values()->all(),
            'lessonPeriods' => $lessonPeriods,
            'statuses' => array_map(fn (AttendanceStatus $s): array => [
                'value' => $s->value,
                'label' => $s->label(),
            ], AttendanceStatus::cases()),
            'filters' => [
                'classroom_id' => $selectedClassroom?->id,
                'subject_id' => $selectedSubject?->id,
                'lesson_period_id' => $firstExisting?->lesson_period_id,
                'date' => $date,
            ],
            'canManage' => $user->can(Permission::AttendanceManage->value),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = $request->validate([
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'lesson_period_id' => ['nullable', 'integer', 'exists:lesson_periods,id'],
            'attendance_date' => ['required', 'date'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'entries.*.status' => ['required', Rule::in(array_column(AttendanceStatus::cases(), 'value'))],
            'entries.*.notes' => ['nullable', 'string', 'max:255'],
        ], [], [
            'classroom_id' => 'rombel',
            'subject_id' => 'mata pelajaran',
            'lesson_period_id' => 'jam pelajaran',
            'attendance_date' => 'tanggal',
            'entries' => 'daftar kehadiran',
        ]);

        $classroom = Classroom::query()->findOrFail((int) $data['classroom_id']);
        $scope = ClassroomScope::classroomIds($actor, $classroom->academic_year_id);
        abort_unless($scope === null || in_array($classroom->id, $scope, true), 403);
        $subject = Subject::query()->findOrFail((int) $data['subject_id']);

        $entries = array_values(array_map(static fn (array $e): array => [
            'student_id' => (int) $e['student_id'],
            'status' => (string) $e['status'],
            'notes' => isset($e['notes']) && trim((string) $e['notes']) !== '' ? trim((string) $e['notes']) : null,
        ], $data['entries']));

        $count = $this->service->recordBatch(
            $classroom,
            $subject,
            isset($data['lesson_period_id']) ? (int) $data['lesson_period_id'] : null,
            (string) $data['attendance_date'],
            $entries,
            $actor,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Kehadiran {$count} siswa tersimpan."]);

        return back();
    }
}
