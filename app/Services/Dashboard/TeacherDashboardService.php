<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\ReportTerm;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\LessonPeriod;
use App\Models\LessonScheduleTeacher;
use App\Models\TeachingAssignment;
use App\Models\TeachingSession;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Services\ReportGrades\GradeSheetBuilder;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Beranda guru: keputusan harian seorang guru, bukan kartu statistik (DESIGN §Beranda staf):
 * mengajar apa hari ini, tugas apa yang perlu dinilai, dan nilai rapor mana yang belum dikirim.
 * Ujian, presensi rombel perwalian, dan izin tetap dari StaffDashboardService.
 *
 * @phpstan-type TodayItem array{key: string, starts_at: string, ends_at: string, period: string, subject: string, classroom: string, state: 'done'|'now'|'next'|'upcoming', substitute: bool, note: string|null}
 */
final class TeacherDashboardService
{
    private const int LIST_LIMIT = 5;

    public function __construct(
        private readonly FeatureFlags $features,
        private readonly GradeSheetBuilder $sheets,
    ) {}

    /**
     * @return array{today: array{date: string, items: list<TodayItem>}, to_grade: array{total: int, items: list<array{id: int, title: string, subject: string, classroom: string, waiting: int, due_at: string}>}|null, report: array{term: string, code: string, assignments: int, submitted: int, items: list<array{id: int, subject: string, classroom: string, students: int, missing: int}>}|null}|null
     */
    public function build(User $user): ?array
    {
        if (! $user->hasRole(Role::Teacher->value)) {
            return null;
        }
        $now = CarbonImmutable::now(AppTimezone::name());
        $year = AcademicYear::query()->where('is_active', true)->first();

        return [
            'today' => $this->today($user, $now, $year),
            'to_grade' => $this->features->enabled(Feature::Assignments) ? $this->toGrade($user, $year) : null,
            'report' => ($this->features->enabled(Feature::ReportCards) && $user->can(Permission::GradesInput->value) && $year !== null)
                ? $this->report($user, $year, $now)
                : null,
        ];
    }

    /**
     * @return array{date: string, items: list<TodayItem>}
     */
    private function today(User $user, CarbonImmutable $now, ?AcademicYear $year): array
    {
        $date = $now->toDateString();
        $items = [];
        if ($year !== null) {
            $sessions = TeachingSession::query()->whereDate('session_date', $date)->where(function ($q) use ($user): void {
                $q->where('original_teacher_id', $user->id)->orWhere('actual_teacher_id', $user->id);
            })->get();
            $handedOver = $sessions->where('original_teacher_id', $user->id)->keyBy('lesson_schedule_id');

            $own = LessonScheduleTeacher::query()
                ->where('user_id', $user->id)->where('weekday', $now->dayOfWeekIso)
                ->whereHas('schedule.classroom', fn ($q) => $q->where('academic_year_id', $year->id)->where('is_active', true))
                ->with(['schedule.classroom:id,name', 'schedule.subject:id,name', 'schedule.period'])
                ->get();
            foreach ($own as $row) {
                $away = $handedOver->get($row->lesson_schedule_id);
                if ($away !== null && in_array($away->status, [TeachingSession::SUBSTITUTED, TeachingSession::OPEN], true)) {
                    continue;
                }
                $items[] = $this->item('own-'.$row->id, $row->schedule->period, $row->schedule->subject->name, $row->schedule->classroom->name, false, $away?->status === TeachingSession::ABSENT ? 'Dicatat tidak mengajar' : null, $now);
            }

            $covering = TeachingSession::query()->with(['period', 'classroom:id,name', 'subject:id,name'])
                ->where('actual_teacher_id', $user->id)->where('status', TeachingSession::SUBSTITUTED)
                ->whereDate('session_date', $date)->get();
            foreach ($covering as $s) {
                $items[] = $this->item('sub-'.$s->id, $s->period, $s->subject->name, $s->classroom->name, true, 'Menggantikan guru lain', $now);
            }
        }
        usort($items, fn (array $a, array $b): int => $a['starts_at'] <=> $b['starts_at']);

        // JP yang sedang berlangsung disorot; bila belum ada, JP terdekat berikutnya.
        $hasNow = collect($items)->contains(fn (array $i): bool => $i['state'] === 'now');
        if (! $hasNow) {
            foreach ($items as $index => $item) {
                if ($item['state'] === 'upcoming') {
                    $items[$index]['state'] = 'next';
                    break;
                }
            }
        }

        return ['date' => $date, 'items' => $items];
    }

    /**
     * @return TodayItem
     */
    private function item(string $key, LessonPeriod $period, string $subject, string $classroom, bool $substitute, ?string $note, CarbonImmutable $now): array
    {
        $start = substr($period->starts_at, 0, 5);
        $end = substr($period->ends_at, 0, 5);
        $clock = $now->format('H:i');
        $state = $clock >= $end ? 'done' : ($clock >= $start ? 'now' : 'upcoming');

        return [
            'key' => $key, 'starts_at' => $start, 'ends_at' => $end, 'period' => $period->name,
            'subject' => $subject, 'classroom' => $classroom, 'state' => $state, 'substitute' => $substitute, 'note' => $note,
        ];
    }

    /**
     * Tugas milik guru yang punya kiriman siswa belum dinilai.
     *
     * @return array{total: int, items: list<array{id: int, title: string, subject: string, classroom: string, waiting: int, due_at: string}>}
     */
    private function toGrade(User $user, ?AcademicYear $year): array
    {
        $rows = DB::table('assignment_submissions')
            ->join('assignments', 'assignments.id', '=', 'assignment_submissions.assignment_id')
            ->join('classrooms', 'classrooms.id', '=', 'assignments.classroom_id')
            ->where('assignments.teacher_id', $user->id)
            ->when($year !== null, fn ($q) => $q->where('classrooms.academic_year_id', $year?->id))
            ->whereNotNull('assignment_submissions.submitted_at')
            ->whereNull('assignment_submissions.score')
            ->groupBy('assignments.id')
            ->orderByRaw('min(assignment_submissions.submitted_at)')
            ->select('assignments.id', DB::raw('count(*) as waiting'))
            ->get();

        $assignments = Assignment::query()->with(['subject:id,name', 'classroom:id,name'])
            ->whereIn('id', $rows->pluck('id')->all())->get()->keyBy('id');
        $items = [];
        foreach ($rows->take(self::LIST_LIMIT) as $row) {
            $a = $assignments->get($row->id);
            if ($a === null) {
                continue;
            }
            $items[] = [
                'id' => $a->id, 'title' => $a->title, 'subject' => $a->subject->name, 'classroom' => $a->classroom->name,
                'waiting' => (int) $row->waiting, 'due_at' => $a->due_at->setTimezone(AppTimezone::name())->toIso8601String(),
            ];
        }

        return ['total' => (int) $rows->sum('waiting'), 'items' => $items];
    }

    /**
     * Kemajuan nilai rapor per mapel-kelas. Jenis rapor yang ditinjau: STS di paruh pertama semester,
     * SAS/SAT sesudahnya.
     *
     * @return array{term: string, code: string, assignments: int, submitted: int, items: list<array{id: int, subject: string, classroom: string, students: int, missing: int}>}
     */
    private function report(User $user, AcademicYear $year, CarbonImmutable $now): array
    {
        $midpoint = $year->starts_on->addDays(intdiv((int) $year->starts_on->diffInDays($year->ends_on), 2));
        $term = $now->toDateString() < $midpoint->toDateString() ? ReportTerm::Mid : ReportTerm::Final;

        /** @var EloquentCollection<int, TeachingAssignment> $assignments */
        $assignments = TeachingAssignment::query()->with(['subject:id,name', 'classroom:id,name'])
            ->where('user_id', $user->id)->where('academic_year_id', $year->id)->get();
        $sheets = $assignments->isEmpty() ? [] : $this->sheets->buildMany($assignments, $term);

        $submitted = 0;
        $pending = [];
        foreach ($assignments as $assignment) {
            $sheet = $sheets[$assignment->id] ?? null;
            if ($sheet === null) {
                continue;
            }
            if ($sheet['submitted_at'] !== null) {
                $submitted++;

                continue;
            }
            $students = $sheet['students'];
            $pending[] = [
                'id' => $assignment->id, 'subject' => $assignment->subject->name, 'classroom' => $assignment->classroom->name,
                'students' => count($students),
                'missing' => count(array_filter($students, fn (array $s): bool => $s['report_score'] === null)),
            ];
        }
        usort($pending, fn (array $a, array $b): int => [$b['missing'], $a['subject']] <=> [$a['missing'], $b['subject']]);

        return [
            'term' => $term->value, 'code' => $term->code($year->semester),
            'assignments' => $assignments->count(), 'submitted' => $submitted, 'items' => array_slice($pending, 0, self::LIST_LIMIT),
        ];
    }
}
