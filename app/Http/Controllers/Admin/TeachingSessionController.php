<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Accounting\CashAccountController;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\LessonSchedule;
use App\Models\LessonScheduleTeacher;
use App\Models\TeachingSession;
use App\Models\User;
use App\Services\Academic\TeachingSessionService;
use App\Support\AppTimezone;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akademik > Presensi Guru per JP (admin) dan JP Pengganti (guru) — ADR-074.
 */
class TeachingSessionController extends Controller
{
    public function __construct(private readonly TeachingSessionService $sessions) {}

    public function index(Request $request): Response
    {
        $today = CarbonImmutable::now(AppTimezone::name());
        $units = UnitScope::unitOptions(CashAccountController::actor($request));
        $unitIds = array_map(fn (array $u): int => (int) $u['value'], $units);
        $unit = in_array($request->integer('unit'), $unitIds, true) ? $request->integer('unit') : ($unitIds[0] ?? 0);
        $raw = $request->string('date')->toString();
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? CarbonImmutable::parse($raw, AppTimezone::name()) : $today;

        $cells = $unit === 0 ? collect() : LessonSchedule::query()->with(['teachers:id,name', 'subject:id,name', 'classroom:id,name', 'period'])
            ->where('weekday', $date->dayOfWeekIso)
            ->whereIn('classroom_id', Classroom::query()->where('unit_id', $unit)->where('is_active', true)->select('id'))->get();
        $sessions = TeachingSession::query()->with('actualTeacher:id,name')->whereDate('session_date', $date->toDateString())
            ->whereIn('lesson_schedule_id', $cells->pluck('id'))->get()->keyBy(fn (TeachingSession $s): string => $s->lesson_schedule_id.':'.$s->original_teacher_id);

        $rows = [];
        foreach ($cells as $cell) {
            foreach ($cell->teachers as $t) {
                $s = $sessions->get($cell->id.':'.$t->id);
                $rows[] = [
                    'key' => $cell->id.':'.$t->id, 'cell_id' => $cell->id, 'teacher_id' => $t->id, 'teacher' => $t->name,
                    'period' => $cell->period->name, 'time' => $cell->period->starts_at.'–'.$cell->period->ends_at, 'starts_at' => $cell->period->starts_at,
                    'classroom' => $cell->classroom->name, 'subject' => $cell->subject->name,
                    'session_id' => $s?->id, 'status' => $s?->status, 'actual' => $s?->actualTeacher?->name, 'note' => $s?->note,
                ];
            }
        }
        usort($rows, fn (array $a, array $b): int => [$a['starts_at'], $a['classroom']] <=> [$b['starts_at'], $b['classroom']]);

        return Inertia::render('admin/academic/teaching-sessions', [
            'rows' => $rows,
            'filters' => ['unit' => $unit, 'date' => $date->toDateString()],
            'unitOptions' => $units,
            'teacherOptions' => User::query()->where('is_active', true)->whereHas('staffProfile')->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u): array => ['value' => (string) $u->id, 'label' => $u->name])->all(),
            'statusLabels' => TeachingSession::LABELS,
        ]);
    }

    public function record(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cell_id' => ['required', 'integer', Rule::exists('lesson_schedules', 'id')],
            'teacher_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in([TeachingSession::TAUGHT, TeachingSession::ABSENT])],
        ]);
        $this->sessions->record(
            LessonSchedule::query()->findOrFail((int) $data['cell_id']), User::query()->findOrFail((int) $data['teacher_id']),
            CarbonImmutable::parse((string) $data['date']), (string) $data['status'], CashAccountController::actor($request),
        );

        return CashAccountController::done('Presensi JP dicatat.');
    }

    public function substitute(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cell_id' => ['required', 'integer', Rule::exists('lesson_schedules', 'id')],
            'teacher_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'substitute_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
        ], [], ['substitute_id' => 'guru pengganti']);
        $this->sessions->assignSubstitute(
            LessonSchedule::query()->findOrFail((int) $data['cell_id']), User::query()->findOrFail((int) $data['teacher_id']),
            CarbonImmutable::parse((string) $data['date']), User::query()->findOrFail((int) $data['substitute_id']), CashAccountController::actor($request),
        );

        return CashAccountController::done('Guru pengganti ditetapkan. Honor JP ini dihitung untuk pengganti.');
    }

    public function clear(Request $request, TeachingSession $session): RedirectResponse
    {
        $this->sessions->clear($session, CashAccountController::actor($request));

        return CashAccountController::done('Catatan JP dihapus.');
    }

    public function markAll(Request $request): RedirectResponse
    {
        $data = $request->validate(['unit_id' => ['required', 'integer', Rule::exists('units', 'id')], 'date' => ['required', 'date_format:Y-m-d']]);
        $unitIds = array_map(fn (array $u): int => (int) $u['value'], UnitScope::unitOptions(CashAccountController::actor($request)));
        abort_unless(in_array((int) $data['unit_id'], $unitIds, true), 403);
        $count = $this->sessions->markAllTaught((int) $data['unit_id'], CarbonImmutable::parse((string) $data['date']), CashAccountController::actor($request));

        return CashAccountController::done($count === 0 ? 'Semua JP hari itu sudah punya catatan.' : "{$count} JP ditandai mengajar.");
    }

    public function mine(Request $request): Response
    {
        $me = CashAccountController::actor($request);
        $today = CarbonImmutable::now(AppTimezone::name())->startOfDay();

        $open = TeachingSession::query()->with(['classroom:id,name', 'subject:id,name', 'period', 'originalTeacher:id,name'])
            ->where('status', TeachingSession::OPEN)->whereDate('session_date', '>=', $today->toDateString())
            ->where('original_teacher_id', '!=', $me->id)->orderBy('session_date')->limit(100)->get();

        $own = LessonScheduleTeacher::query()->with(['schedule.classroom:id,name', 'schedule.subject:id,name', 'schedule.period'])->where('user_id', $me->id)->get();
        $until = $today->addDays(13);
        $mySessions = TeachingSession::query()->with('actualTeacher:id,name')->where('original_teacher_id', $me->id)
            ->whereBetween('session_date', [$today->toDateString(), $until->toDateString()])->get()
            ->keyBy(fn (TeachingSession $s): string => $s->lesson_schedule_id.':'.$s->session_date->toDateString());

        $upcoming = [];
        for ($d = $today; $d->lte($until); $d = $d->addDay()) {
            foreach ($own->where('weekday', $d->dayOfWeekIso) as $row) {
                $s = $mySessions->get($row->lesson_schedule_id.':'.$d->toDateString());
                $upcoming[] = [
                    'key' => $row->lesson_schedule_id.':'.$d->toDateString(), 'cell_id' => $row->lesson_schedule_id, 'date' => $d->toDateString(),
                    'date_label' => $d->translatedFormat('l, d F'), 'time' => $row->schedule->period->starts_at.'–'.$row->schedule->period->ends_at,
                    'starts_at' => $row->schedule->period->starts_at,
                    'classroom' => $row->schedule->classroom->name, 'subject' => $row->schedule->subject->name,
                    'session_id' => $s?->id, 'status' => $s?->status, 'actual' => $s?->actualTeacher?->name,
                ];
            }
        }
        usort($upcoming, fn (array $a, array $b): int => [$a['date'], $a['starts_at']] <=> [$b['date'], $b['starts_at']]);

        return Inertia::render('admin/academic/my-teaching-sessions', [
            'open' => $open->map(fn (TeachingSession $s): array => [
                'id' => $s->id, 'date_label' => $s->session_date->translatedFormat('l, d F Y'), 'time' => $s->period->starts_at.'–'.$s->period->ends_at,
                'classroom' => $s->classroom->name, 'subject' => $s->subject->name, 'from' => $s->originalTeacher->name, 'note' => $s->note,
                'conflict' => $this->sessions->conflictFor($me, $s->session_date, $s->period, $s->id),
            ])->values()->all(),
            'upcoming' => $upcoming,
            'statusLabels' => TeachingSession::LABELS,
        ]);
    }

    public function release(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cell_id' => ['required', 'integer', Rule::exists('lesson_schedules', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['note' => 'catatan']);
        $this->sessions->release(
            LessonSchedule::query()->findOrFail((int) $data['cell_id']), CashAccountController::actor($request),
            CarbonImmutable::parse((string) $data['date']), isset($data['note']) ? (string) $data['note'] : null,
        );

        return CashAccountController::done('JP dilepas. Guru lain yang bebas pada jam itu sudah diberi tahu.');
    }

    public function claim(Request $request, TeachingSession $session): RedirectResponse
    {
        $this->sessions->claim($session, CashAccountController::actor($request));

        return CashAccountController::done('JP berhasil Anda ambil. Honornya dihitung untuk Anda.');
    }

    public function withdraw(Request $request, TeachingSession $session): RedirectResponse
    {
        $this->sessions->withdraw($session, CashAccountController::actor($request));

        return CashAccountController::done('JP ditarik kembali.');
    }
}
