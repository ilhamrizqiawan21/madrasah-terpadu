<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\Achievement;
use App\Enums\ReportTerm;
use App\Models\Classroom;
use App\Models\ReportLock;
use App\Models\TeachingAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Pemantauan rapor untuk kepala madrasah (rapor-sts FR-KPL-01..04): progres kirim nilai,
 * kelas terkunci, rerata, guru yang belum mengirim, sebaran ketercapaian, kinerja input guru.
 * Seluruh lembar nilai dibangun sekali lewat GradeSheetBuilder::buildMany.
 *
 * @phpstan-type ClassRow array{id: int, name: string, grade: string, homeroom: string|null, submitted: int, total: int, locked: bool, average: string|null, below_students: int}
 * @phpstan-type PendingRow array{teacher: string, subject: string, classes: list<string>, missing: string}
 * @phpstan-type Distribution array{grade: string, very_good: int, good: int, fair: int, not_achieved: int, count: int}
 * @phpstan-type Dashboard array{stats: array{submitted: int, total: int, percent: int, teachers_pending: int, teachers_total: int, locked: int, classes: int, average: string|null}, classes: list<ClassRow>, pending: list<PendingRow>, distribution: list<Distribution>}
 */
final class ReportMonitorService
{
    public function __construct(private readonly GradeSheetBuilder $sheets) {}

    /**
     * @return Collection<int, Classroom>
     */
    public function classrooms(?int $academicYearId, ?int $unitId, ?string $grade = null): Collection
    {
        return Classroom::query()
            ->with('homeroomTeacher:id,name')
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($grade !== null && $grade !== '', fn (Builder $q) => $q->where('grade', $grade))
            ->orderBy('grade')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  Collection<int, Classroom>  $classrooms
     * @return Dashboard
     */
    public function dashboard(Collection $classrooms, ReportTerm $term): array
    {
        [$assignments, $sheets] = $this->load($classrooms, $term);
        $locked = ReportLock::query()->whereIn('classroom_id', $classrooms->modelKeys())->where('term', $term->value)->pluck('classroom_id')->flip();
        $byClass = $assignments->groupBy('classroom_id');

        $classes = [];
        $allScores = [];
        $distribution = [];
        // Rombel tanpa wali kelas & tanpa mapel (mis. rombel cadangan) tidak dipantau.
        $classrooms = $classrooms->filter(fn (Classroom $c): bool => $c->homeroom_teacher_id !== null || $byClass->has($c->id))->values();
        foreach ($classrooms as $classroom) {
            $list = $byClass->get($classroom->id) ?? collect();
            $scores = [];
            $belowStudents = [];
            foreach ($list as $a) {
                $sheet = $sheets[$a->id];
                // Nilai yang belum dikirim guru masih bisa berubah: tidak ikut rerata & sebaran.
                if ($sheet['submitted_at'] === null) {
                    continue;
                }
                foreach ($sheet['students'] as $s) {
                    if ($s['report_score'] === null) {
                        continue;
                    }
                    $scores[] = $s['report_score'];
                    $allScores[] = $s['report_score'];
                    if ($s['achievement'] === Achievement::NotAchieved->value) {
                        $belowStudents[$s['student_id']] = true;
                    }
                    $distribution[$classroom->grade][$s['achievement']] = ($distribution[$classroom->grade][$s['achievement']] ?? 0) + 1;
                }
            }
            $classes[] = [
                'id' => $classroom->id,
                'name' => $classroom->name,
                'grade' => $classroom->grade,
                'homeroom' => $classroom->homeroomTeacher?->name,
                'submitted' => $list->filter(fn (TeachingAssignment $a): bool => $sheets[$a->id]['submitted_at'] !== null)->count(),
                'total' => $list->count(),
                'locked' => $locked->has($classroom->id),
                'average' => self::average($scores),
                'below_students' => count($belowStudents),
            ];
        }

        $pendingAssignments = $assignments->filter(fn (TeachingAssignment $a): bool => $sheets[$a->id]['submitted_at'] === null);
        $teachers = $assignments->pluck('user_id')->unique();
        $submitted = $assignments->count() - $pendingAssignments->count();

        return [
            'stats' => [
                'submitted' => $submitted,
                'total' => $assignments->count(),
                'percent' => $assignments->isEmpty() ? 0 : (int) round(100 * $submitted / $assignments->count()),
                'teachers_pending' => $pendingAssignments->pluck('user_id')->unique()->count(),
                'teachers_total' => $teachers->count(),
                'locked' => $locked->count(),
                'classes' => $classrooms->count(),
                'average' => self::average($allScores),
            ],
            'classes' => $classes,
            'pending' => $this->pending($pendingAssignments, $sheets),
            'distribution' => $this->distribution($distribution),
        ];
    }

    /**
     * Kinerja input guru: per guru jumlah mapel-kelas, LM, sumatif/tes lengkap, terkirim.
     *
     * @param  Collection<int, Classroom>  $classrooms
     * @return list<array{teacher: string, assignments: int, scopes: int, summative_filled: int, test_filled: int, submitted: int, percent: int, last_submitted_at: string|null}>
     */
    public function teachers(Collection $classrooms, ReportTerm $term): array
    {
        [$assignments, $sheets] = $this->load($classrooms, $term);

        return array_values($assignments
            ->groupBy('user_id')
            ->map(function ($list) use ($sheets): array {
                $submitted = $list->filter(fn (TeachingAssignment $a): bool => $sheets[$a->id]['submitted_at'] !== null);
                $last = $submitted->map(fn (TeachingAssignment $a): string => (string) $sheets[$a->id]['submitted_at'])->max();

                return [
                    'teacher' => $list->first()->teacher->name,
                    'assignments' => $list->count(),
                    'scopes' => $list->sum(fn (TeachingAssignment $a): int => count(array_filter($sheets[$a->id]['scopes'], fn (array $s): bool => $s['counted']))),
                    'summative_filled' => $list->filter(fn (TeachingAssignment $a): bool => $sheets[$a->id]['summative_filled'])->count(),
                    'test_filled' => $list->filter(fn (TeachingAssignment $a): bool => $sheets[$a->id]['test_filled'])->count(),
                    'submitted' => $submitted->count(),
                    'percent' => (int) round(100 * $submitted->count() / max(1, $list->count())),
                    'last_submitted_at' => $last,
                ];
            })
            ->sortBy(fn (array $r): string => sprintf('%03d %s', $r['percent'], mb_strtoupper($r['teacher'])))
            ->values()
            ->all());
    }

    /**
     * @param  Collection<int, Classroom>  $classrooms
     * @return array{0: Collection<int, TeachingAssignment>, 1: array<int, array<string, mixed>>}
     */
    private function load(Collection $classrooms, ReportTerm $term): array
    {
        $assignments = TeachingAssignment::query()
            ->with(['subject:id,code,name,report_position', 'teacher:id,name', 'classroom:id,name,grade'])
            ->whereIn('classroom_id', $classrooms->modelKeys())
            ->whereIn('academic_year_id', $classrooms->pluck('academic_year_id')->unique())
            ->get();

        return [$assignments, $this->sheets->buildMany($assignments, $term)];
    }

    /**
     * @param  Collection<int, TeachingAssignment>  $pending
     * @param  array<int, array<string, mixed>>  $sheets
     * @return list<PendingRow>
     */
    private function pending(Collection $pending, array $sheets): array
    {
        return array_values($pending
            ->groupBy(fn (TeachingAssignment $a): string => "{$a->user_id}:{$a->subject_id}")
            ->map(function ($list) use ($sheets): array {
                $missing = [];
                foreach ($list as $a) {
                    $sheet = $sheets[$a->id];
                    if (! $sheet['summative_filled']) {
                        $missing['Sumatif (SUM)'] = true;
                    }
                    if (! $sheet['test_filled']) {
                        $missing["Nilai {$sheet['test_code']}"] = true;
                    }
                }
                $first = $list->first();

                return [
                    'teacher' => $first->teacher->name,
                    'subject' => $first->subject->name,
                    'classes' => array_values($list->map(fn (TeachingAssignment $a): string => $a->classroom->name)->sort()->values()->all()),
                    'missing' => $missing === [] ? 'Belum dikirim' : implode(', ', array_keys($missing)),
                ];
            })
            ->sortBy(fn (array $r): string => mb_strtoupper($r['teacher'].' '.$r['subject']))
            ->values()
            ->all());
    }

    /**
     * @param  array<string, array<string, int>>  $counts
     * @return list<Distribution>
     */
    private function distribution(array $counts): array
    {
        $rows = [];
        foreach ($counts as $grade => $byLevel) {
            $total = array_sum($byLevel);
            $pct = fn (Achievement $a): int => $total === 0 ? 0 : (int) round(100 * ($byLevel[$a->value] ?? 0) / $total);
            $rows[] = [
                'grade' => (string) $grade,
                'very_good' => $pct(Achievement::VeryGood),
                'good' => $pct(Achievement::Good),
                'fair' => $pct(Achievement::Fair),
                'not_achieved' => $pct(Achievement::NotAchieved),
                'count' => $total,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<int>  $scores
     */
    private static function average(array $scores): ?string
    {
        return $scores === [] ? null : number_format(array_sum($scores) / count($scores), 1, '.', '');
    }
}
