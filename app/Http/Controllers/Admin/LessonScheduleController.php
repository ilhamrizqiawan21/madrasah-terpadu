<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\LessonPeriodKind;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\Room;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\LessonScheduleChecker;
use App\Services\Academic\LessonScheduleExport;
use App\Services\Academic\LessonScheduleService;
use App\Services\Academic\TeacherAvailabilityService;
use App\Services\Documents\Letterhead;
use App\Services\Documents\PdfRenderer;
use App\Support\AppTimezone;
use App\Support\SchoolContext;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Akademik > Jam Pelajaran dan Jadwal Pelajaran Mingguan (matriks rombel × hari × slot).
 */
class LessonScheduleController extends Controller
{
    public const array WEEKDAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    /** Kolom hari untuk jadwal guru: Senin-Sabtu, ditambah Minggu bila memang ada jadwal. */
    private const int SUNDAY = 7;

    public function __construct(private readonly LessonScheduleService $service) {}

    public function periods(Request $request): Response
    {
        $unitId = $request->integer('unit') ?: null;
        $search = trim($request->string('search')->toString());

        $paginator = LessonPeriod::query()
            ->with('unit:id,name')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($search !== '', fn (Builder $q) => $q->whereLike('name', "%{$search}%"))
            ->orderBy('unit_id')->orderByRaw('weekday is not null')->orderBy('weekday')->orderBy('sort_order')->orderBy('starts_at')->orderBy('id')
            ->paginate(50)->withQueryString();

        return Inertia::render('admin/academic/lesson-periods', [
            'rows' => [
                'data' => array_values(array_map(fn (LessonPeriod $p): array => [
                    'id' => $p->id, 'unit_id' => $p->unit_id, 'unit_name' => $p->unit->name, 'name' => $p->name,
                    'starts_at' => $p->starts_at, 'ends_at' => $p->ends_at, 'sort_order' => $p->sort_order,
                    'kind' => $p->kind->value, 'kind_label' => $p->kind->label(),
                    'weekday' => $p->weekday, 'weekday_label' => $p->weekday === null ? null : LessonScheduleService::DAY_LABELS[$p->weekday] ?? null,
                ], $paginator->items())),
                'meta' => [
                    'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(),
                ],
            ],
            'filters' => ['search' => $search, 'unit' => $unitId],
            'unitOptions' => $this->unitOptions(),
            'kindOptions' => LessonPeriodKind::options(),
            'weekdayOptions' => array_map(fn (int $k, string $v): array => ['value' => (string) $k, 'label' => $v], array_keys(LessonScheduleService::DAY_LABELS), LessonScheduleService::DAY_LABELS),
            'presetOptions' => array_map(fn (string $k, array $v): array => ['value' => $k, 'label' => $v['label']], array_keys(LessonScheduleService::PRESETS), LessonScheduleService::PRESETS),
            'emptyUnitIds' => Unit::query()->where('is_active', true)->whereDoesntHave('lessonPeriods')->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all(),
        ]);
    }

    public function applyPreset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'preset' => ['required', 'string', Rule::in(array_keys(LessonScheduleService::PRESETS))],
        ], [], ['unit_id' => 'unit', 'preset' => 'preset jenjang']);

        $count = $this->service->applyPreset(Unit::query()->findOrFail((int) $data['unit_id']), (string) $data['preset'], $this->actor($request));

        return $this->done("{$count} slot jam pelajaran dibuat dari preset.");
    }

    public function storePeriod(Request $request): RedirectResponse
    {
        $this->service->savePeriod(null, $this->periodData($request, null), $this->actor($request));

        return $this->done('Slot jam pelajaran ditambahkan.');
    }

    public function updatePeriod(Request $request, LessonPeriod $period): RedirectResponse
    {
        $this->service->savePeriod($period, $this->periodData($request, $period), $this->actor($request));

        return $this->done('Slot jam pelajaran diperbarui.');
    }

    public function destroyPeriod(Request $request, LessonPeriod $period): RedirectResponse
    {
        $this->service->deletePeriod($period, $this->actor($request));

        return $this->done('Slot jam pelajaran dihapus.');
    }

    public function schedule(Request $request): Response|SymfonyResponse
    {
        $context = SchoolContext::resolve($request->session());
        $units = Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'code', 'name', 'head_user_id', 'attendance_settings']);
        $unit = $units->firstWhere('id', $request->integer('unit')) ?? $units->firstWhere('code', $context['unit']) ?? $units->first();
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');

        $classrooms = $unit === null || $yearId === null ? collect() : Classroom::query()
            ->where('unit_id', $unit->id)->where('academic_year_id', $yearId)->where('is_active', true)
            ->orderBy('grade')->orderBy('name')->get(['id', 'grade', 'name']);
        $classroom = $classrooms->firstWhere('id', $request->integer('classroom')) ?? $classrooms->first();

        $allPeriods = $unit === null ? collect() : LessonPeriod::query()->where('unit_id', $unit->id)
            ->orderBy('sort_order')->orderBy('starts_at')->get();
        $days = $unit === null ? self::WEEKDAYS : $this->service->schoolDays($unit);
        // Slot yang berlaku per hari (slot khusus hari menggantikan slot umum).
        $dayPeriodIds = collect($days)->mapWithKeys(fn (string $label, int $day): array => [
            $day => LessonScheduleService::periodsForDay($allPeriods, $day)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
        ]);
        $usedIds = $dayPeriodIds->flatten()->unique();
        // Baris tabel: slot yang berlaku di minimal satu hari, urut waktu.
        $periods = $allPeriods->filter(fn (LessonPeriod $p): bool => $usedIds->contains($p->id))
            ->sortBy([['sort_order', 'asc'], ['starts_at', 'asc'], ['weekday', 'asc']])->values();
        $applies = fn (int $day, LessonPeriod $p): bool => in_array($p->id, $dayPeriodIds->get($day, []), true);

        $cells = $classroom === null ? [] : LessonSchedule::query()
            ->with(['subject:id,name,code', 'teachers:id,name', 'room:id,name'])
            ->where('classroom_id', $classroom->id)
            ->orderBy('weekday')->orderBy('lesson_period_id')
            ->get()
            ->map(fn (LessonSchedule $s): array => [
                'weekday' => $s->weekday, 'period_id' => $s->lesson_period_id,
                'subject_id' => $s->subject_id, 'subject' => $s->subject->name,
                'teacher_id' => $s->teacher_id, 'teacher' => $s->teachers->pluck('name')->implode(', '),
                'co_teacher_ids' => $s->teachers->pluck('id')->map(fn (mixed $id): int => (int) $id)->reject(fn (int $id): bool => $id === $s->teacher_id)->values()->all(),
                'room_id' => $s->room_id, 'room' => $s->room?->name,
            ])->values()->all();

        if ($classroom !== null && in_array($request->query('export'), ['pdf', 'excel'], true)) {
            $time = fn (LessonPeriod $p): string => substr((string) $p->starts_at, 0, 5).'–'.substr((string) $p->ends_at, 0, 5);
            $byCell = collect($cells)->keyBy(fn (array $c): string => $c['weekday'].'-'.$c['period_id']);
            if ($request->query('export') === 'excel') {
                return TableExport::respond(
                    $request,
                    'Jadwal Pelajaran '.$classroom->name,
                    ($unit->name ?? '').' · Tahun ajaran aktif',
                    ['No', 'Hari', 'Jam ke', 'Waktu', 'Mata pelajaran', 'Guru', 'Ruang'],
                    fn (): array => TableExport::numbered(collect($days)->flatMap(fn (string $day, int $num) => LessonScheduleService::periodsForDay($allPeriods, $num)
                        ->filter(fn (LessonPeriod $p): bool => $p->kind === LessonPeriodKind::Lesson)
                        ->map(fn (LessonPeriod $p): ?array => ($c = $byCell->get($num.'-'.$p->id)) ? [$day, $p->name, $time($p), $c['subject'], $c['teacher'], $c['room']] : null)
                        ->filter())->values()->all()),
                );
            }

            return app(PdfRenderer::class)->download('jadwal-'.Str::slug($classroom->name).'.pdf', 'pdf.timetable', [
                'kop' => app(Letterhead::class)->forUnit($unit),
                'title' => 'Jadwal '.$classroom->name,
                'heading' => 'Jadwal Pelajaran Rombel '.$classroom->name,
                'subtitle' => ($unit->name ?? '').' · Tahun ajaran '.(AcademicYear::query()->whereKey($yearId)->value('name') ?? ''),
                'days' => $days,
                'rows' => $periods->map(fn (LessonPeriod $p): array => [
                    'label' => $p->name.($p->weekday !== null ? ' ('.$days[$p->weekday].')' : ''), 'time' => $time($p),
                    'is_break' => $p->kind !== LessonPeriodKind::Lesson, 'note' => $p->kind->label(),
                    'cells' => collect($days)->mapWithKeys(fn (string $d, int $num): array => [$num => ! $applies($num, $p) ? ['title' => '–', 'sub' => null] : (($c = $byCell->get($num.'-'.$p->id))
                        ? ['title' => $c['subject'], 'sub' => $c['teacher'].($c['room'] ? ' · '.$c['room'] : '')] : null)])->all(),
                ])->values()->all(),
            ], 'a4', 'landscape');
        }

        return Inertia::render('admin/academic/lesson-schedule', [
            'weekdays' => array_map(fn (int $k, string $v): array => ['value' => $k, 'label' => $v], array_keys($days), $days),
            'dayPeriodIds' => $dayPeriodIds->all(),
            'check' => $unit === null || $yearId === null ? null : app(LessonScheduleChecker::class)->check($unit, (int) $yearId),
            'unitOptions' => $units->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->values()->all(),
            'unitId' => $unit?->id,
            'classroomOptions' => $classrooms->map(fn (Classroom $c): array => ['value' => (string) $c->id, 'label' => $c->name])->values()->all(),
            'classroomId' => $classroom?->id,
            'classroomName' => $classroom?->name,
            'periods' => $periods->map(fn (LessonPeriod $p): array => [
                'id' => $p->id, 'name' => $p->name, 'starts_at' => $p->starts_at, 'ends_at' => $p->ends_at,
                'kind' => $p->kind->value, 'kind_label' => $p->kind->label(), 'weekday' => $p->weekday,
            ])->values()->all(),
            'cells' => $cells,
            'subjectOptions' => $unit === null ? [] : Subject::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code'])
                ->map(fn (Subject $s): array => ['value' => (string) $s->id, 'label' => "{$s->name} ({$s->code})"])->values()->all(),
            'teacherOptions' => User::query()->role(Role::Teacher->value)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u): array => ['value' => (string) $u->id, 'label' => $u->name])->values()->all(),
            'roomOptions' => $unit === null ? [] : Room::query()->whereHas('building', fn (Builder $q) => $q->where('unit_id', $unit->id))->orderBy('name')->get(['id', 'name'])
                ->map(fn (Room $r): array => ['value' => (string) $r->id, 'label' => $r->name])->values()->all(),
        ]);
    }

    /**
     * Editor matriks semua rombel satu unit untuk satu hari (U-16 / T-1706): baris = jam, kolom = rombel.
     * Pilihan sel = penugasan rombel itu; simpan & kosongkan memakai endpoint plot/clear yang sama.
     */
    public function matrix(Request $request): Response
    {
        $context = SchoolContext::resolve($request->session());
        $units = Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'code', 'name', 'head_user_id', 'attendance_settings']);
        $unit = $units->firstWhere('id', $request->integer('unit')) ?? $units->firstWhere('code', $context['unit']) ?? $units->first();
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');
        $days = $unit === null ? [] : $this->service->schoolDays($unit);
        $day = array_key_exists($request->integer('day'), $days) ? $request->integer('day') : (int) (array_key_first($days) ?? 1);

        $classrooms = $unit === null || $yearId === null ? collect() : Classroom::query()
            ->where('unit_id', $unit->id)->where('academic_year_id', $yearId)->where('is_active', true)
            ->orderBy('grade')->orderBy('name')->get(['id', 'grade', 'name']);
        $periods = $unit === null ? collect() : LessonScheduleService::periodsForDay(LessonPeriod::query()->where('unit_id', $unit->id)->get(), $day);

        $cells = LessonSchedule::query()
            ->with(['subject:id,name,code', 'teachers:id,name', 'room:id,name'])
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->where('weekday', $day)
            ->get()
            ->map(fn (LessonSchedule $s): array => [
                'classroom_id' => $s->classroom_id, 'period_id' => $s->lesson_period_id,
                'subject_id' => $s->subject_id, 'subject_code' => $s->subject->code, 'subject' => $s->subject->name,
                'teacher_id' => $s->teacher_id, 'teachers' => $s->teachers->pluck('name')->implode(', '),
                'co_teacher_ids' => $s->teachers->pluck('id')->map(fn (mixed $id): int => (int) $id)->reject(fn (int $id): bool => $id === $s->teacher_id)->values()->all(),
                'room_id' => $s->room_id, 'room' => $s->room?->name,
            ])->values()->all();

        $check = $unit === null || $yearId === null ? null : app(LessonScheduleChecker::class)->check($unit, (int) $yearId);
        $remaining = collect($check['loads'] ?? [])->keyBy(fn (array $l): string => $l['teacher_id'].'-'.$l['subject_id'].'-'.$l['classroom_id']);

        $options = TeachingAssignment::query()
            ->with(['teacher:id,name', 'subject:id,name,code'])
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->where('academic_year_id', $yearId)
            ->get()
            ->sortBy(fn (TeachingAssignment $a): string => $a->subject->code)
            ->groupBy('classroom_id')
            ->map(fn ($group) => $group->map(fn (TeachingAssignment $a): array => [
                'subject_id' => $a->subject_id, 'subject_code' => $a->subject->code, 'subject' => $a->subject->name,
                'teacher_id' => $a->user_id, 'teacher' => $a->teacher->name,
                'remaining' => $remaining->get($a->user_id.'-'.$a->subject_id.'-'.$a->classroom_id)['remaining'] ?? null,
            ])->values()->all());

        return Inertia::render('admin/academic/lesson-schedule-matrix', [
            'unitOptions' => $units->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->values()->all(),
            'unitId' => $unit?->id,
            'days' => array_map(fn (int $k, string $v): array => ['value' => $k, 'label' => $v], array_keys($days), $days),
            'day' => $day,
            'classrooms' => $classrooms->map(fn (Classroom $c): array => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'periods' => $periods->map(fn (LessonPeriod $p): array => [
                'id' => $p->id, 'name' => $p->name, 'starts_at' => $p->starts_at, 'ends_at' => $p->ends_at,
                'is_lesson' => $p->kind === LessonPeriodKind::Lesson, 'kind_label' => $p->kind->label(),
            ])->values()->all(),
            'cells' => $cells,
            'options' => (object) $options->all(),
            'check' => $check,
        ]);
    }

    /**
     * Cetak induk unit: matriks semua rombel × hari + rekap beban guru bertanda tangan kepala sekolah (T-1707).
     * ?export=pdf (unduh), ?export=pdf&preview=1 (tampil di tab baru), ?export=excel (dua lembar).
     */
    public function master(Request $request): SymfonyResponse
    {
        $data = $request->validate([
            'unit' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'export' => ['required', Rule::in(['pdf', 'excel'])],
        ]);
        $unit = Unit::query()->findOrFail((int) $data['unit']);
        $year = AcademicYear::query()->where('is_active', true)->first();
        abort_if($year === null, 404);

        $export = app(LessonScheduleExport::class);
        $master = $export->build($unit, $year->id);
        $subtitle = $unit->name.' · Tahun ajaran '.$year->name;
        $filename = 'jadwal-induk-'.Str::slug($unit->code).'-'.now(AppTimezone::name())->format('Ymd');

        if ($data['export'] === 'excel') {
            $path = tempnam(sys_get_temp_dir(), 'jadwal_').'.xlsx';
            $export->toXlsx($unit, $master, $subtitle, $path);

            return response()->download($path, "{$filename}.xlsx")->deleteFileAfterSend(true);
        }

        return app(PdfRenderer::class)->download("{$filename}.pdf", 'pdf.timetable-master', [
            'kop' => app(Letterhead::class)->forUnit($unit),
            'title' => 'Jadwal induk '.$unit->name,
            'heading' => 'Jadwal Pelajaran Induk',
            'subtitle' => $subtitle,
            'data' => $master,
            'signNip' => $export->headNip($unit),
        ], 'a4', 'landscape', true, $request->boolean('preview'));
    }

    public function plot(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'classroom_id' => ['required', 'integer', Rule::exists('classrooms', 'id')],
            'parallel_ids' => ['array', 'max:10'],
            'parallel_ids.*' => ['integer', 'distinct'],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'lesson_period_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'teacher_id' => ['required', 'integer'],
            'co_teacher_ids' => ['array', 'max:4'],
            'co_teacher_ids.*' => ['integer', 'distinct'],
            'room_id' => ['nullable', 'integer'],
        ], [], ['subject_id' => 'mata pelajaran', 'teacher_id' => 'guru pengampu', 'co_teacher_ids' => 'guru pendamping', 'room_id' => 'ruangan', 'lesson_period_id' => 'slot jam']);

        $classroom = Classroom::query()->findOrFail((int) $data['classroom_id']);
        $period = LessonPeriod::query()->where('unit_id', $classroom->unit_id)->findOrFail((int) $data['lesson_period_id']);
        Subject::query()->where('unit_id', $classroom->unit_id)->findOrFail((int) $data['subject_id']);
        $teacherIds = array_values(array_unique([(int) $data['teacher_id'], ...array_map(intval(...), $data['co_teacher_ids'] ?? [])]));
        $validTeachers = User::query()->role(Role::Teacher->value)->where('is_active', true)->whereIn('id', $teacherIds)->count();
        abort_unless($validTeachers === count($teacherIds), 404);
        $roomId = isset($data['room_id']) ? (int) $data['room_id'] : null;
        // Editor matriks tidak mengirim ruang: pertahankan ruang sel yang sudah ada.
        if (! $request->has('room_id')) {
            $roomId = LessonSchedule::query()->where('classroom_id', $classroom->id)->where('weekday', (int) $data['weekday'])
                ->where('lesson_period_id', $period->id)->value('room_id');
            $roomId = $roomId === null ? null : (int) $roomId;
        }
        if ($roomId !== null) {
            Room::query()->whereHas('building', fn (Builder $q) => $q->where('unit_id', $classroom->unit_id))->findOrFail($roomId);
        }

        // Rombel paralel harus satu unit dan satu tahun ajaran dengan rombel utama.
        $parallel = Classroom::query()
            ->whereIn('id', array_map(intval(...), $data['parallel_ids'] ?? []))
            ->where('unit_id', $classroom->unit_id)
            ->where('academic_year_id', $classroom->academic_year_id)
            ->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();

        $this->service->plot([$classroom->id, ...$parallel], (int) $data['weekday'], $period, (int) $data['subject_id'], $teacherIds, $roomId, $this->actor($request));

        // U-16: guru di jam "tidak bisa" tetap disimpan, tetapi diberi peringatan.
        $availability = app(TeacherAvailabilityService::class);
        if (collect($teacherIds)->contains(fn (int $id): bool => $availability->isUnavailable($id, (int) $data['weekday'], $period->id))) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'Jadwal tersimpan, tetapi guru ini ditandai tidak bisa mengajar di jam tersebut.']);

            return back();
        }

        return $this->done('Jadwal tersimpan.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'classroom_id' => ['required', 'integer', Rule::exists('classrooms', 'id')],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'lesson_period_id' => ['required', 'integer', Rule::exists('lesson_periods', 'id')],
        ]);

        $this->service->clear(
            Classroom::query()->findOrFail((int) $data['classroom_id']),
            (int) $data['weekday'],
            LessonPeriod::query()->findOrFail((int) $data['lesson_period_id']),
            $this->actor($request),
        );

        return $this->done('Sel jadwal dikosongkan.');
    }

    /**
     * @return array{unit_id: int, weekday: int|null, name: string, starts_at: string, ends_at: string, sort_order: int, kind: LessonPeriodKind}
     */
    private function periodData(Request $request, ?LessonPeriod $period): array
    {
        // Pilihan "tiap hari sekolah" dikirim sebagai 'all' (Select tidak menerima nilai kosong).
        if (in_array($request->input('weekday'), ['all', ''], true)) {
            $request->merge(['weekday' => null]);
        }

        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'weekday' => ['nullable', 'integer', 'between:1,7'],
            'name' => ['required', 'string', 'max:30', Rule::unique('lesson_periods', 'name')->where('unit_id', $request->integer('unit_id'))
                ->where(fn ($q) => $request->filled('weekday') ? $q->where('weekday', $request->integer('weekday')) : $q->whereNull('weekday'))->ignore($period?->id)],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:99'],
            'kind' => ['required', Rule::enum(LessonPeriodKind::class)],
        ], [], ['unit_id' => 'unit', 'weekday' => 'hari', 'name' => 'nama slot', 'starts_at' => 'jam mulai', 'ends_at' => 'jam selesai', 'sort_order' => 'urutan', 'kind' => 'jenis slot']);

        return [
            'unit_id' => (int) $data['unit_id'],
            'weekday' => isset($data['weekday']) ? (int) $data['weekday'] : null,
            'name' => trim((string) $data['name']),
            'starts_at' => (string) $data['starts_at'],
            'ends_at' => (string) $data['ends_at'],
            'sort_order' => (int) $data['sort_order'],
            'kind' => LessonPeriodKind::from((string) $data['kind']),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function unitOptions(): array
    {
        return array_values(Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->all());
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

    /**
     * Jadwal mengajar guru yang sedang masuk (tahun ajaran aktif), per hari lalu urut jam. Hanya lihat.
     */
    public function mine(Request $request): Response|SymfonyResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');

        $rows = $yearId === null ? collect() : LessonSchedule::query()
            ->with(['subject:id,name', 'classroom:id,name,unit_id', 'classroom.unit:id,code,name,head_user_id', 'room:id,name', 'period:id,name,starts_at,ends_at'])
            ->whereHas('teachers', fn (Builder $q) => $q->whereKey($user->id))
            ->whereHas('classroom', fn (Builder $q) => $q->where('academic_year_id', $yearId))
            ->get()
            ->sortBy(fn (LessonSchedule $s): string => $s->weekday.'-'.$s->period->starts_at);

        $weekdays = self::WEEKDAYS + ($rows->contains('weekday', self::SUNDAY) ? [self::SUNDAY => 'Minggu'] : []);
        $days = [];
        foreach ($weekdays as $num => $label) {
            $days[] = [
                'weekday' => $num,
                'label' => $label,
                'lessons' => $rows->where('weekday', $num)->values()->map(fn (LessonSchedule $s): array => [
                    'period' => $s->period->name,
                    'starts_at' => substr($s->period->starts_at, 0, 5),
                    'ends_at' => substr($s->period->ends_at, 0, 5),
                    'subject' => $s->subject->name,
                    'classroom' => $s->classroom->name,
                    'unit' => $s->classroom->unit->code,
                    'room' => $s->room?->name,
                ])->all(),
            ];
        }

        if (in_array($request->query('export'), ['pdf', 'excel'], true)) {
            /** @var User $me */
            $me = $request->user();
            if ($request->query('export') === 'excel') {
                return TableExport::respond(
                    $request,
                    'Jadwal Mengajar '.$me->name,
                    'Tahun ajaran aktif',
                    ['No', 'Hari', 'Jam ke', 'Waktu', 'Mata pelajaran', 'Rombel', 'Ruang'],
                    fn (): array => TableExport::numbered($rows->map(fn (LessonSchedule $s): array => [
                        $weekdays[$s->weekday] ?? $s->weekday, $s->period->name, substr((string) $s->period->starts_at, 0, 5).'–'.substr((string) $s->period->ends_at, 0, 5),
                        $s->subject->name, $s->classroom->name, $s->room?->name,
                    ])->values()->all()),
                    'portrait',
                );
            }
            $slots = $rows->map(fn (LessonSchedule $s) => $s->period)->unique(fn ($p): string => $p->starts_at.'-'.$p->ends_at)->sortBy('starts_at')->values();

            return app(PdfRenderer::class)->download('jadwal-mengajar.pdf', 'pdf.timetable', [
                'kop' => app(Letterhead::class)->forUnit($rows->first()?->classroom->unit),
                'title' => 'Jadwal mengajar '.$me->name,
                'heading' => 'Jadwal Mengajar',
                'subtitle' => $me->name.' · '.$rows->count().' jam pelajaran per minggu',
                'days' => $weekdays,
                'withSignature' => false,
                'rows' => $slots->map(fn ($p): array => [
                    'label' => $p->name, 'time' => substr((string) $p->starts_at, 0, 5).'–'.substr((string) $p->ends_at, 0, 5), 'is_break' => false,
                    'cells' => collect($weekdays)->mapWithKeys(fn (string $d, int $num): array => [$num => ($s = $rows->first(fn (LessonSchedule $x): bool => $x->weekday === $num && $x->period->starts_at === $p->starts_at))
                        ? ['title' => $s->subject->name, 'sub' => $s->classroom->name.($s->room ? ' · '.$s->room->name : '')] : null])->all(),
                ])->all(),
            ], 'a4', 'landscape');
        }

        return Inertia::render('admin/academic/my-schedule', [
            'days' => $days,
            'totalLessons' => $rows->count(),
            'today' => (int) now(AppTimezone::name())->isoWeekday(),
        ]);
    }
}
