<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\LessonPeriodKind;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\LessonPeriod;
use App\Models\TeacherUnavailability;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\LessonScheduleService;
use App\Services\Academic\TeacherAvailabilityService;
use App\Support\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akademik > Ketersediaan Guru: matriks hari × jam pelajaran yang bisa diklik (U-16 / T-1702).
 */
class TeacherAvailabilityController extends Controller
{
    public function __construct(
        private readonly TeacherAvailabilityService $service,
        private readonly LessonScheduleService $schedule,
    ) {}

    public function index(Request $request): Response
    {
        $context = SchoolContext::resolve($request->session());
        $units = Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'code', 'name', 'attendance_settings']);
        $unit = $units->firstWhere('id', $request->integer('unit')) ?? $units->firstWhere('code', $context['unit']) ?? $units->first();

        $teachers = User::query()->role(Role::Teacher->value)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $teacher = $teachers->firstWhere('id', $request->integer('teacher')) ?? $teachers->first();

        $periods = $unit === null ? collect() : LessonPeriod::query()->where('unit_id', $unit->id)->get();
        $days = $unit === null ? [] : $this->schedule->schoolDays($unit);

        $blocked = $unit === null || $teacher === null ? [] : TeacherUnavailability::query()
            ->where('user_id', $teacher->id)->where('unit_id', $unit->id)
            ->get(['weekday', 'lesson_period_id'])
            ->map(fn (TeacherUnavailability $u): string => $u->weekday.'-'.$u->lesson_period_id)->values()->all();

        $counts = $unit === null ? collect() : TeacherUnavailability::query()->where('unit_id', $unit->id)
            ->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id');

        return Inertia::render('admin/academic/teacher-availability', [
            'unitOptions' => $units->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->values()->all(),
            'unitId' => $unit?->id,
            'teacherOptions' => $teachers->map(fn (User $u): array => [
                'value' => (string) $u->id, 'label' => $u->name, 'blocked' => (int) ($counts[$u->id] ?? 0),
            ])->values()->all(),
            'teacherId' => $teacher?->id,
            'days' => collect($days)->map(fn (string $label, int $day): array => [
                'value' => $day,
                'label' => $label,
                'periods' => LessonScheduleService::periodsForDay($periods, $day)->map(fn (LessonPeriod $p): array => [
                    'id' => $p->id, 'name' => $p->name, 'starts_at' => $p->starts_at, 'ends_at' => $p->ends_at,
                    'is_lesson' => $p->kind === LessonPeriodKind::Lesson, 'kind_label' => $p->kind->label(),
                ])->all(),
            ])->values()->all(),
            'blocked' => $blocked,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'teacher_id' => ['required', 'integer'],
            'slots' => ['present', 'array', 'max:100'],
            'slots.*.weekday' => ['required', 'integer', 'between:1,7'],
            'slots.*.lesson_period_id' => ['required', 'integer'],
        ], [], ['teacher_id' => 'guru', 'slots' => 'slot']);

        $teacher = User::query()->role(Role::Teacher->value)->where('is_active', true)->findOrFail((int) $data['teacher_id']);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $count = $this->service->replace(
            $teacher,
            Unit::query()->findOrFail((int) $data['unit_id']),
            array_values(array_map(fn (array $s): array => ['weekday' => (int) $s['weekday'], 'lesson_period_id' => (int) $s['lesson_period_id']], $data['slots'])),
            $actor,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $count === 0
            ? "{$teacher->name} tersedia di semua jam."
            : "Ketersediaan {$teacher->name} disimpan: {$count} jam ditandai tidak bisa."]);

        return back();
    }
}
