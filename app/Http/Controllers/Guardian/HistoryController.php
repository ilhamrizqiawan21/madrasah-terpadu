<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Enums\AttendanceStatus;
use App\Enums\BehaviorRecordStatus;
use App\Enums\Feature;
use App\Enums\PointCategory;
use App\Http\Controllers\Controller;
use App\Models\AttendanceDay;
use App\Models\BehaviorRecord;
use App\Models\HabitLog;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\Surah;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Services\Ppdb\PpdbPortalService;
use App\Support\AppTimezone;
use App\Support\GuardianContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HistoryController extends Controller
{
    private const int LIMIT_PER_SECTION = 15;

    public function __construct(
        private readonly FeatureFlags $features,
        private readonly PpdbPortalService $ppdbPortal,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = GuardianContext::activeStudent($user, $request->session());
        $ppdb = $this->ppdbPortal->guardianOverview($user, false);

        if ($student === null) {
            return Inertia::render('guardian/history', [
                'history' => null,
                'ppdb' => $ppdb,
            ]);
        }

        return Inertia::render('guardian/history', [
            'ppdb' => $ppdb,
            'history' => [
                'student' => [
                    'id' => $student->id,
                    'name' => $student->name,
                ],
                'attendance' => $this->features->enabled(Feature::Attendance)
                    ? $this->attendance($student)
                    : null,
                'behavior' => $this->features->enabled(Feature::Behavior)
                    ? $this->behavior($student)
                    : null,
                'habits' => $this->features->enabled(Feature::Habits)
                    ? $this->habits($student)
                    : null,
                'quran' => $this->features->enabled(Feature::Quran)
                    ? $this->quran($student)
                    : null,
            ],
        ]);
    }

    /**
     * @return list<array{id: int, date: string, status: string, status_label: string, tone: string, checked_in_at: ?string, checked_out_at: ?string}>
     */
    private function attendance(Student $student): array
    {
        $tz = AppTimezone::name();

        return array_values(AttendanceDay::query()
            ->where('student_id', $student->id)
            ->orderByDesc('school_date')
            ->limit(self::LIMIT_PER_SECTION)
            ->get()
            ->map(fn (AttendanceDay $day): array => [
                'id' => $day->id,
                'date' => $day->school_date->toDateString(),
                'status' => $day->status->value,
                'status_label' => $day->status->label(),
                'tone' => match ($day->status) {
                    AttendanceStatus::Present => 'success',
                    AttendanceStatus::Late, AttendanceStatus::Excused, AttendanceStatus::Sick => 'warning',
                    AttendanceStatus::Absent => 'danger',
                },
                'checked_in_at' => $day->checked_in_at?->setTimezone($tz)->format('H.i'),
                'checked_out_at' => $day->checked_out_at?->setTimezone($tz)->format('H.i'),
            ])
            ->values()
            ->all());
    }

    /**
     * @return list<array{id: int, date: string, title: string, category: string, category_label: string, points: int, note: ?string}>
     */
    private function behavior(Student $student): array
    {
        return array_values(BehaviorRecord::query()
            ->with('pointRule:id,name')
            ->where('student_id', $student->id)
            ->where('status', BehaviorRecordStatus::Active)
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->limit(self::LIMIT_PER_SECTION)
            ->get()
            ->map(fn (BehaviorRecord $record): array => [
                'id' => $record->id,
                'date' => $record->occurred_on->toDateString(),
                'title' => $record->pointRule->name,
                'category' => $record->category->value,
                'category_label' => $record->category->label(),
                'points' => $record->category === PointCategory::Violation ? -$record->points : $record->points,
                'note' => $record->note,
            ])
            ->values()
            ->all());
    }

    /**
     * @return list<array{id: int, date: string, name: string, aspect_label: string, done: bool, verification: string, note: ?string}>
     */
    private function habits(Student $student): array
    {
        return array_values(HabitLog::query()
            ->with('item:id,name,aspect')
            ->where('student_id', $student->id)
            ->orderByDesc('log_date')
            ->orderByDesc('id')
            ->limit(self::LIMIT_PER_SECTION)
            ->get()
            ->map(fn (HabitLog $log): array => [
                'id' => $log->id,
                'date' => $log->log_date->toDateString(),
                'name' => $log->item->name,
                'aspect_label' => $log->item->aspect->label(),
                'done' => $log->done,
                'verification' => $log->verification,
                'note' => $log->note,
            ])
            ->values()
            ->all());
    }

    /**
     * @return list<array{id: int, date: string, kind: string, type: ?string, summary: string, final_score: ?float, predicate: ?string, passed: ?bool}>
     */
    private function quran(Student $student): array
    {
        $records = MemorizationRecord::query()
            ->with('material:id,title')
            ->where('student_id', $student->id)
            ->orderByDesc('recorded_on')
            ->orderByDesc('id')
            ->limit(self::LIMIT_PER_SECTION)
            ->get();

        if ($records->isEmpty()) {
            return [];
        }

        $surahNames = Surah::query()->pluck('name_latin', 'number')->all();

        return array_values($records
            ->map(function (MemorizationRecord $record) use ($surahNames): array {
                $summary = '—';
                if ($record->kind === 'quran' && $record->surah_from !== null && $record->surah_to !== null) {
                    $fromName = $surahNames[$record->surah_from] ?? "Surah {$record->surah_from}";
                    $toName = $surahNames[$record->surah_to] ?? "Surah {$record->surah_to}";
                    $summary = $record->surah_from === $record->surah_to
                        ? "{$fromName}: {$record->ayah_from}–{$record->ayah_to}"
                        : "{$fromName}:{$record->ayah_from} – {$toName}:{$record->ayah_to}";
                } elseif ($record->material !== null) {
                    $summary = $record->material->title;
                }

                return [
                    'id' => $record->id,
                    'date' => $record->recorded_on->toDateString(),
                    'kind' => $record->kind,
                    'type' => $record->type,
                    'summary' => $summary,
                    'final_score' => $record->final_score,
                    'predicate' => $record->predicate,
                    'passed' => $record->passed,
                ];
            })
            ->values()
            ->all());
    }
}
