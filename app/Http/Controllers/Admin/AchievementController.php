<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\PointRule;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\Behavior\AchievementService;
use App\Support\AcademicYearFilter;
use App\Support\ClassroomScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Prestasi siswa berpoin (ADR-036). */
class AchievementController extends Controller
{
    public function __construct(private readonly AchievementService $service) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', BehaviorRecord::class);
        $user = $this->actor($request);
        $year = AcademicYear::query()->where('is_active', true)->first();
        [$viewYear, $yearOptions] = AcademicYearFilter::resolve($request);
        $archived = $request->boolean('arsip');
        $scopeClassrooms = ClassroomScope::classroomIds($user, $year?->id);
        $scopeStudents = ClassroomScope::studentIds($user, $viewYear?->id);
        $search = trim((string) $request->query('search', ''));
        $level = (string) $request->query('level', '');

        $items = StudentAchievement::query()
            ->with(['student:id,nis,name', 'behaviorRecord:id,points,status,evidence_path', 'archiver:id,name'])
            ->when($archived, fn ($q) => $q->onlyTrashed())
            ->when($viewYear !== null, fn ($q) => $q->where('academic_year_id', $viewYear->id))
            ->when($scopeStudents !== null, fn ($q) => $q->whereIn('student_id', $scopeStudents))
            ->when(array_key_exists($level, StudentAchievement::LEVELS), fn ($q) => $q->where('level', $level))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', "%{$search}%")
                ->orWhereHas('student', fn ($s) => $s->where('name', 'like', "%{$search}%"))))
            ->orderByDesc('achieved_on')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $points = PointRule::query()->active()->whereNull('unit_id')->where('code', 'like', 'PRS-%')->pluck('points', 'code');

        return Inertia::render('admin/behavior/achievements', [
            'achievements' => [
                'data' => collect($items->items())->map(fn (StudentAchievement $a): array => [
                    'id' => $a->id,
                    'student_name' => $a->student->name,
                    'student_nis' => $a->student->nis,
                    'title' => $a->title,
                    'level_label' => StudentAchievement::LEVELS[$a->level] ?? $a->level,
                    'rank_label' => StudentAchievement::RANKS[$a->rank] ?? $a->rank,
                    'organizer' => $a->organizer,
                    'achieved_on' => $a->achieved_on->toDateString(),
                    'points' => $a->behaviorRecord?->points,
                    'certificate_url' => $a->behaviorRecord?->evidence_path !== null
                        ? route('admin.behavior.evidence', ['behaviorRecord' => $a->behavior_record_id])
                        : null,
                    'archived_at' => $a->archived_at?->toIso8601String(),
                    'archived_by' => $a->archiver?->name,
                    'archive_reason' => $a->archive_reason,
                ])->all(),
                'meta' => [
                    'current_page' => $items->currentPage(),
                    'last_page' => $items->lastPage(),
                    'total' => $items->total(),
                ],
            ],
            'classrooms' => $year === null ? [] : Classroom::query()
                ->with('unit:id,code')
                ->where('academic_year_id', $year->id)->where('is_active', true)
                ->when($scopeClassrooms !== null, fn ($q) => $q->whereIn('id', $scopeClassrooms))
                ->orderBy('grade')->orderBy('name')
                ->get(['id', 'unit_id', 'name'])
                ->map(fn (Classroom $c): array => ['id' => $c->id, 'label' => ($c->unit->code ?? '').' · '.$c->name])
                ->all(),
            'students' => $year === null ? [] : Enrollment::query()->activeStudents()
                ->with('student:id,nis,name')
                ->where('academic_year_id', $year->id)
                ->when($scopeClassrooms !== null, fn ($q) => $q->whereIn('classroom_id', $scopeClassrooms))
                ->get(['student_id', 'classroom_id'])
                ->map(fn (Enrollment $e): array => ['student_id' => $e->student_id, 'classroom_id' => $e->classroom_id, 'name' => $e->student->name, 'nis' => $e->student->nis])
                ->sortBy('name')->values()->all(),
            'levels' => collect(StudentAchievement::LEVELS)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all(),
            'ranks' => collect(StudentAchievement::RANKS)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all(),
            'pointMatrix' => $points->all(),
            'filters' => ['search' => $search, 'level' => $level, 'year' => $request->integer('year') ?: null, 'arsip' => $archived],
            'years' => $yearOptions,
            'canManage' => $user->can('create', BehaviorRecord::class),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', BehaviorRecord::class);
        $user = $this->actor($request);

        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'title' => ['required', 'string', 'max:200'],
            'level' => ['required', Rule::in(array_keys(StudentAchievement::LEVELS))],
            'rank' => ['required', Rule::in(array_map('strval', array_keys(StudentAchievement::RANKS)))],
            'organizer' => ['nullable', 'string', 'max:150'],
            'achieved_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
            'certificate' => ['nullable', 'image', 'max:4096'],
        ], [], [
            'student_id' => 'siswa', 'title' => 'nama prestasi', 'level' => 'tingkat', 'rank' => 'peringkat',
            'organizer' => 'penyelenggara', 'achieved_on' => 'tanggal', 'certificate' => 'foto sertifikat',
        ]);

        $allowed = ClassroomScope::studentIds($user);
        abort_if($allowed !== null && ! in_array((int) $data['student_id'], $allowed, true), 403, 'Siswa di luar rombel Anda.');

        $achievement = $this->service->create($user, [
            'student_id' => (int) $data['student_id'],
            'title' => (string) $data['title'],
            'level' => (string) $data['level'],
            'rank' => (string) $data['rank'],
            'organizer' => isset($data['organizer']) ? (string) $data['organizer'] : null,
            'achieved_on' => (string) $data['achieved_on'],
            'note' => isset($data['note']) ? (string) $data['note'] : null,
        ], $request->file('certificate'));
        $points = $achievement->behaviorRecord?->points;

        return back()->with('success', 'Prestasi tersimpan'.($points !== null ? " dan siswa mendapat {$points} poin prestasi." : '. Aturan poinnya nonaktif, jadi tidak ada poin.'));
    }

    public function destroy(Request $request, StudentAchievement $achievement): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan']);
        Gate::authorize('create', BehaviorRecord::class);
        $user = $this->actor($request);
        $allowed = ClassroomScope::studentIds($user);
        abort_if($allowed !== null && ! in_array($achievement->student_id, $allowed, true), 403);

        $this->service->archive($user, $achievement, (string) $data['reason']);

        return back()->with('success', 'Prestasi diarsipkan dan poinnya dibatalkan. Data tetap tersimpan di arsip.');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
