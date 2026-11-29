<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\ClassCleanlinessAward;
use App\Models\ClassCleanlinessScore;
use App\Models\Classroom;
use App\Models\User;
use App\Services\Behavior\CleanlinessService;
use App\Support\ClassroomScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Penilaian kebersihan kelas dan poin kelompok bulanan (ADR-036). */
class CleanlinessController extends Controller
{
    public function __construct(private readonly CleanlinessService $service) {}

    public function index(Request $request): Response
    {
        Gate::authorize('create', BehaviorRecord::class);
        $user = $this->actor($request);
        $now = CarbonImmutable::now('Asia/Makassar');
        $date = (string) $request->query('date', $now->toDateString());
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : $now->toDateString();
        $period = (string) $request->query('period', $now->format('Y-m'));
        $period = preg_match('/^\d{4}-\d{2}$/', $period) ? $period : $now->format('Y-m');

        $year = AcademicYear::query()->where('is_active', true)->first();
        $scope = ClassroomScope::classroomIds($user, $year?->id);

        $classrooms = $year === null ? collect() : Classroom::query()
            ->with('unit:id,code')
            ->where('academic_year_id', $year->id)->where('is_active', true)
            ->when($scope !== null, fn ($q) => $q->whereIn('id', $scope))
            ->orderBy('unit_id')->orderBy('grade')->orderBy('name')
            ->get(['id', 'unit_id', 'name']);
        $ids = array_values($classrooms->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        $labels = $classrooms->mapWithKeys(fn (Classroom $c): array => [$c->id => ($c->unit->code ?? '').' · '.$c->name]);

        $scores = ClassCleanlinessScore::query()->whereIn('classroom_id', $ids)->whereDate('scored_on', $date)->get()->keyBy('classroom_id');

        $awards = ClassCleanlinessAward::query()->where('period', $period)->whereIn('classroom_id', $ids)->get(['classroom_id', 'kind'])
            ->map(fn (ClassCleanlinessAward $a): string => $a->classroom_id.':'.$a->kind)->all();

        $ranking = array_map(fn (array $r): array => [
            ...$r,
            'label' => $labels[$r['classroom_id']] ?? '—',
            'awarded_top' => in_array($r['classroom_id'].':top', $awards, true),
            'awarded_low' => in_array($r['classroom_id'].':low', $awards, true),
        ], $this->service->ranking($period, $ids));

        return Inertia::render('admin/behavior/cleanliness', [
            'rows' => $classrooms->map(fn (Classroom $c): array => [
                'classroom_id' => $c->id,
                'label' => $labels[$c->id],
                'floor' => $scores[$c->id]->floor ?? null,
                'trash' => $scores[$c->id]->trash ?? null,
                'shelf' => $scores[$c->id]->shelf ?? null,
                'arrangement' => $scores[$c->id]->arrangement ?? null,
                'note' => $scores[$c->id]->note ?? '',
            ])->values()->all(),
            'ranking' => $ranking,
            'filters' => ['date' => $date, 'period' => $period],
            'canAward' => $scope === null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', BehaviorRecord::class);
        $user = $this->actor($request);

        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'rows.*.floor' => ['required', 'integer', 'between:0,25'],
            'rows.*.trash' => ['required', 'integer', 'between:0,25'],
            'rows.*.shelf' => ['required', 'integer', 'between:0,25'],
            'rows.*.arrangement' => ['required', 'integer', 'between:0,25'],
            'rows.*.note' => ['nullable', 'string', 'max:255'],
        ], [], ['rows' => 'nilai kelas']);

        $scope = ClassroomScope::classroomIds($user);
        $rows = array_values(array_map(fn (array $r): array => [
            'classroom_id' => (int) $r['classroom_id'], 'floor' => (int) $r['floor'], 'trash' => (int) $r['trash'],
            'shelf' => (int) $r['shelf'], 'arrangement' => (int) $r['arrangement'], 'note' => isset($r['note']) ? (string) $r['note'] : null,
        ], $data['rows']));
        abort_if($scope !== null && array_diff(array_column($rows, 'classroom_id'), $scope) !== [], 403);

        $count = $this->service->saveDay($user, CarbonImmutable::parse($data['date'])->toDateString(), $rows);

        return back()->with('success', "Nilai kebersihan {$count} kelas tersimpan.");
    }

    public function award(Request $request, Classroom $classroom): RedirectResponse
    {
        Gate::authorize('create', BehaviorRecord::class);
        $user = $this->actor($request);
        abort_if(ClassroomScope::classroomIds($user) !== null, 403, 'Hanya admin, kepala, atau BK yang memberi poin kelas.');

        $data = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'kind' => ['required', Rule::in(['top', 'low'])],
        ]);

        $count = $this->service->award($user, $classroom, $data['period'], $data['kind']);

        return back()->with('success', "Poin diberikan ke {$count} siswa {$classroom->name}.");
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
