<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Domain\Grading\AchievementResolver;
use App\Domain\Grading\CompetencyDescriber;
use App\Domain\Grading\GradeCalculator;
use App\Domain\Grading\RemedialScoreCalculator;
use App\Enums\RemedialComponent;
use App\Enums\RemedialParticipantStatus;
use App\Enums\ReportTerm;
use App\Models\AcademicYear;
use App\Models\AssessmentScope;
use App\Models\Classroom;
use App\Models\CompetencyOverride;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\GradingConfig;
use App\Models\RemedialParticipant;
use App\Models\ReportKktpDefault;
use App\Models\ReportLock;
use App\Models\Student;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Lembar nilai satu penugasan untuk satu jenis rapor (ADR-043): dipakai halaman guru,
 * ekspor format RDM, cetak rapor, dan leger. Kueri tetap, tidak bergantung jumlah siswa.
 *
 * @phpstan-type ScopeRow array{id: int, sequence: int, summary: string, kktp: int, include_in_mid: bool, learning_objective_id: int|null, counted: bool}
 * @phpstan-type StudentRow array{student_id: int, nis: string, nisn: string|null, name: string, gender: string|null, scores: array<int, string|null>, mid_test: string|null, final_test: string|null, remedial_originals: array{scopes: array<int, string|null>, mid_test: string|null, final_test: string|null}, average: string|null, report_score: int|null, achievement: string|null, achievement_label: string|null, description: string|null, description_edited: bool, status: string}
 * @phpstan-type Sheet array{config: array<string, int>, weights: array{summative: int, mid_test: int, final_test: int}, test_code: string, scopes: list<ScopeRow>, students: list<StudentRow>, submitted_at: string|null, locked: bool, complete: bool, summative_filled: bool, test_filled: bool}
 */
final class GradeSheetBuilder
{
    /** @return Sheet */
    public function build(TeachingAssignment $assignment, ReportTerm $term): array
    {
        return $this->buildMany(new EloquentCollection([$assignment]), $term)[$assignment->id];
    }

    /**
     * Lembar nilai banyak penugasan sekaligus (status nilai, leger, pemantauan kepala).
     * Jumlah kueri tetap, tidak bergantung jumlah penugasan maupun siswa.
     *
     * @param  EloquentCollection<int, TeachingAssignment>  $assignments
     * @return array<int, Sheet>
     */
    public function buildMany(EloquentCollection $assignments, ReportTerm $term): array
    {
        if ($assignments->isEmpty()) {
            return [];
        }

        $ids = $assignments->modelKeys();
        $semesters = AcademicYear::query()->whereIn('id', $assignments->pluck('academic_year_id')->unique())->pluck('semester', 'id');
        $grades = Classroom::query()->whereIn('id', $assignments->pluck('classroom_id')->unique())->pluck('grade', 'id');
        $configs = GradingConfig::query()->whereIn('teaching_assignment_id', $ids)->get()->keyBy('teaching_assignment_id');
        $kktpDefaults = ReportKktpDefault::query()
            ->whereIn('subject_id', $assignments->pluck('subject_id')->unique())
            ->get(['subject_id', 'grade', 'kktp'])
            ->mapWithKeys(fn (ReportKktpDefault $d): array => ["{$d->subject_id}:{$d->grade}" => $d->kktp]);

        /** @var Collection<int, Collection<int, AssessmentScope>> $scopesByAssignment */
        $scopesByAssignment = AssessmentScope::query()->with('sourceAssignment:id,title,report_scope_id')->whereIn('teaching_assignment_id', $ids)->orderBy('sequence')->get()->groupBy('teaching_assignment_id');
        $scopeIds = $scopesByAssignment->flatten()->pluck('id');
        /** @var Collection<string, string|null> $summative */
        $summative = SummativeScore::query()
            ->whereIn('assessment_scope_id', $scopeIds)
            ->get(['assessment_scope_id', 'student_id', 'score'])
            ->mapWithKeys(fn (SummativeScore $s): array => ["{$s->assessment_scope_id}:{$s->student_id}" => $s->score]);
        /** @var Collection<string, string|null> $tests */
        $tests = TestScore::query()
            ->whereIn('teaching_assignment_id', $ids)
            ->get(['teaching_assignment_id', 'student_id', 'term', 'score'])
            ->mapWithKeys(fn (TestScore $t): array => ["{$t->teaching_assignment_id}:{$t->student_id}:{$t->term->value}" => $t->score]);
        $overrides = CompetencyOverride::query()
            ->whereIn('teaching_assignment_id', $ids)
            ->where('term', $term->value)
            ->get(['teaching_assignment_id', 'student_id', 'description'])
            ->mapWithKeys(fn (CompetencyOverride $o): array => ["{$o->teaching_assignment_id}:{$o->student_id}" => $o->description]);
        $submissions = GradeSubmission::query()->whereIn('teaching_assignment_id', $ids)->where('term', $term->value)->get()->keyBy('teaching_assignment_id');
        $locked = ReportLock::query()->whereIn('classroom_id', $assignments->pluck('classroom_id')->unique())->where('term', $term->value)->pluck('classroom_id')->flip();
        $rosters = $this->rosters($assignments);

        // Ambil seluruh hasil remedial yang dinilai dalam 1 kueri (tanpa N+1, ADR-051 butir 2 & 7).
        /** @var array<string, list<string>> $remedialByKey */
        $remedialByKey = [];
        $remedialRows = RemedialParticipant::query()
            ->join('remedial_programs', 'remedial_programs.id', '=', 'remedial_participants.remedial_program_id')
            ->whereIn('remedial_programs.teaching_assignment_id', $ids)
            ->where('remedial_participants.status', RemedialParticipantStatus::Scored->value)
            ->whereNotNull('remedial_participants.applied_score')
            ->get([
                'remedial_programs.teaching_assignment_id',
                'remedial_programs.component',
                'remedial_programs.assessment_scope_id',
                'remedial_participants.student_id',
                'remedial_participants.applied_score',
            ]);

        foreach ($remedialRows as $row) {
            $comp = (string) $row->getAttribute('component');
            $taId = (int) $row->getAttribute('teaching_assignment_id');
            $stuId = (int) $row->getAttribute('student_id');
            $applied = (string) $row->getAttribute('applied_score');
            $key = $comp === RemedialComponent::Scope->value
                ? 'scope:'.(int) $row->getAttribute('assessment_scope_id').":{$stuId}"
                : "{$comp}:{$taId}:{$stuId}";
            $remedialByKey[$key][] = $applied;
        }

        $sheets = [];
        foreach ($assignments as $assignment) {
            $grade = (string) $grades->get($assignment->classroom_id);
            $stored = $configs->get($assignment->id);
            $config = $stored === null
                ? ['kktp' => (int) ($kktpDefaults->get("{$assignment->subject_id}:{$grade}") ?? GradingConfig::DEFAULTS['kktp']), ...array_diff_key(GradingConfig::DEFAULTS, ['kktp' => true])]
                : array_map(fn (string $key): int => (int) $stored->getAttribute($key), array_combine(array_keys(GradingConfig::DEFAULTS), array_keys(GradingConfig::DEFAULTS)));
            $semester = $semesters->get($assignment->academic_year_id);
            $testCode = $semester === null ? 'SAS' : $term->code($semester);
            $weights = $this->weights($config, $term);
            $scopes = $scopesByAssignment->get($assignment->id) ?? collect();
            $counted = $scopes->filter(fn (AssessmentScope $s): bool => $term === ReportTerm::Final || $s->include_in_mid);

            $students = [];
            foreach ($rosters["{$assignment->classroom_id}:{$assignment->academic_year_id}"] ?? [] as $student) {
                $remedialScopes = [];
                $byScope = $scopes->mapWithKeys(function (AssessmentScope $s) use ($summative, $remedialByKey, $student, &$remedialScopes): array {
                    $raw = $summative->get("{$s->id}:{$student->id}");
                    $appliedList = $remedialByKey["scope:{$s->id}:{$student->id}"] ?? [];
                    if ($appliedList !== []) {
                        $effective = RemedialScoreCalculator::highestEffective($raw, $appliedList);
                        if ($effective !== null && ($raw === null || bccomp($effective, RemedialScoreCalculator::normalize($raw), 2) !== 0)) {
                            $remedialScopes[$s->id] = $raw;
                        }

                        return [$s->id => $effective];
                    }

                    return [$s->id => $raw];
                });

                $rawMid = $tests->get("{$assignment->id}:{$student->id}:".ReportTerm::Mid->value);
                $midApplied = $remedialByKey[RemedialComponent::MidTest->value.":{$assignment->id}:{$student->id}"] ?? [];
                $midTest = $rawMid;
                $remedialMidOriginal = null;
                if ($midApplied !== []) {
                    $effectiveMid = RemedialScoreCalculator::highestEffective($rawMid, $midApplied);
                    $midTest = $effectiveMid;
                    if ($effectiveMid !== null && ($rawMid === null || bccomp($effectiveMid, RemedialScoreCalculator::normalize($rawMid), 2) !== 0)) {
                        $remedialMidOriginal = $rawMid;
                    }
                }

                $rawFinal = $tests->get("{$assignment->id}:{$student->id}:".ReportTerm::Final->value);
                $finalApplied = $remedialByKey[RemedialComponent::FinalTest->value.":{$assignment->id}:{$student->id}"] ?? [];
                $finalTest = $rawFinal;
                $remedialFinalOriginal = null;
                if ($finalApplied !== []) {
                    $effectiveFinal = RemedialScoreCalculator::highestEffective($rawFinal, $finalApplied);
                    $finalTest = $effectiveFinal;
                    if ($effectiveFinal !== null && ($rawFinal === null || bccomp($effectiveFinal, RemedialScoreCalculator::normalize($rawFinal), 2) !== 0)) {
                        $remedialFinalOriginal = $rawFinal;
                    }
                }

                $average = GradeCalculator::average($counted->map(fn (AssessmentScope $s): ?string => $byScope->get($s->id)));
                $score = GradeCalculator::round(GradeCalculator::weighted([
                    ['score' => $average, 'weight' => $weights['summative']],
                    ['score' => $midTest, 'weight' => $weights['mid_test']],
                    ['score' => $finalTest, 'weight' => $weights['final_test']],
                ]));
                $achievement = AchievementResolver::resolve($score, $config['kktp']);
                $override = $overrides->get("{$assignment->id}:{$student->id}");

                $students[] = [
                    'student_id' => $student->id,
                    'nis' => $student->nis,
                    'nisn' => $student->nisn,
                    'name' => $student->name,
                    'gender' => $student->gender->value,
                    'scores' => $byScope->all(),
                    'mid_test' => $midTest,
                    'final_test' => $finalTest,
                    'remedial_originals' => [
                        'scopes' => $remedialScopes,
                        'mid_test' => $remedialMidOriginal,
                        'final_test' => $remedialFinalOriginal,
                    ],
                    'average' => $average,
                    'report_score' => $score,
                    'achievement' => $achievement?->value,
                    'achievement_label' => $achievement?->label(),
                    'description' => CompetencyDescriber::describe($achievement, array_values($counted->map(fn (AssessmentScope $s): array => [
                        'sequence' => $s->sequence,
                        'summary' => $s->summary,
                        'kktp' => $s->kktp,
                        'score' => $byScope->get($s->id),
                    ])->all()), $score === null ? null : $override),
                    'description_edited' => $override !== null && $score !== null,
                    'status' => $this->status($average, $midTest, $finalTest, $weights, $testCode),
                ];
            }

            $sheets[$assignment->id] = [
                'config' => $config,
                'weights' => $weights,
                'test_code' => $testCode,
                'scopes' => array_values($scopes->map(fn (AssessmentScope $s): array => [
                    'id' => $s->id,
                    'sequence' => $s->sequence,
                    'summary' => $s->summary,
                    'kktp' => $s->kktp,
                    'include_in_mid' => $s->include_in_mid,
                    'learning_objective_id' => $s->learning_objective_id,
                    'source_assignment' => $s->sourceAssignment === null ? null : ['id' => $s->sourceAssignment->id, 'title' => $s->sourceAssignment->title],
                    'counted' => $term === ReportTerm::Final || $s->include_in_mid,
                ])->all()),
                'students' => $students,
                'submitted_at' => $submissions->get($assignment->id)?->submitted_at->toIso8601String(),
                'locked' => $locked->has($assignment->classroom_id),
                'complete' => $students !== [] && collect($students)->every(fn (array $s): bool => $s['report_score'] !== null),
                'summative_filled' => $students !== [] && ($weights['summative'] === 0 || ($counted->isNotEmpty() && collect($students)->every(fn (array $s): bool => $s['average'] !== null))),
                'test_filled' => $students !== [] && collect($students)->every(fn (array $s): bool => ($weights['mid_test'] === 0 || $s['mid_test'] !== null) && ($weights['final_test'] === 0 || $s['final_test'] !== null)),
            ];
        }

        return $sheets;
    }

    /**
     * Siswa aktif per rombel+semester, urut nama seperti template RDM.
     *
     * @param  EloquentCollection<int, TeachingAssignment>  $assignments
     * @return array<string, list<Student>>
     */
    private function rosters(EloquentCollection $assignments): array
    {
        $rosters = [];
        Enrollment::query()
            ->with('student:id,nis,nisn,name,gender,status')
            ->whereIn('classroom_id', $assignments->pluck('classroom_id')->unique())
            ->whereIn('academic_year_id', $assignments->pluck('academic_year_id')->unique())
            ->activeStudents()
            ->get()
            ->each(function (Enrollment $e) use (&$rosters): void {
                $rosters["{$e->classroom_id}:{$e->academic_year_id}"][] = $e->student;
            });

        foreach ($rosters as $key => $list) {
            usort($list, fn (Student $a, Student $b): int => strcmp(mb_strtoupper($a->name), mb_strtoupper($b->name)));
            $rosters[$key] = $list;
        }

        return $rosters;
    }

    /**
     * KKTP & bobot tersimpan; bila belum ada, bawaan dengan KKTP dari "Nilai KKTP" operator.
     *
     * @return array<string, int>
     */
    public function config(TeachingAssignment $assignment): array
    {
        $stored = GradingConfig::query()->where('teaching_assignment_id', $assignment->id)->first();

        return $stored === null
            ? ['kktp' => $this->defaultKktp($assignment), ...array_diff_key(GradingConfig::DEFAULTS, ['kktp' => true])]
            : array_map(fn (string $key): int => (int) $stored->getAttribute($key), array_combine(array_keys(GradingConfig::DEFAULTS), array_keys(GradingConfig::DEFAULTS)));
    }

    public function defaultKktp(TeachingAssignment $assignment): int
    {
        $grade = $assignment->classroom()->value('grade');

        return (int) (ReportKktpDefault::query()
            ->where('subject_id', $assignment->subject_id)
            ->where('grade', $grade)
            ->value('kktp') ?? GradingConfig::DEFAULTS['kktp']);
    }

    /**
     * Siswa aktif di rombel penugasan, urut nama seperti template RDM.
     *
     * @return Collection<int, Student>
     */
    public function students(TeachingAssignment $assignment): Collection
    {
        return Enrollment::query()
            ->with('student:id,nis,nisn,name,status')
            ->where('classroom_id', $assignment->classroom_id)
            ->where('academic_year_id', $assignment->academic_year_id)
            // Siswa terhapus (soft delete) atau tidak aktif tidak masuk lembar nilai.
            ->activeStudents()
            ->get()
            ->map(fn (Enrollment $e): Student => $e->student)
            ->sortBy(fn (Student $s): string => mb_strtoupper($s->name))
            ->values();
    }

    /**
     * @param  array<string, int>  $config
     * @return array{summative: int, mid_test: int, final_test: int}
     */
    private function weights(array $config, ReportTerm $term): array
    {
        return $term === ReportTerm::Mid
            ? ['summative' => $config['mid_weight_summative'], 'mid_test' => $config['mid_weight_test'], 'final_test' => 0]
            : ['summative' => $config['final_weight_summative'], 'mid_test' => $config['final_weight_mid_test'], 'final_test' => $config['final_weight_final_test']];
    }

    /**
     * @param  array{summative: int, mid_test: int, final_test: int}  $weights
     */
    private function status(?string $average, ?string $midTest, ?string $finalTest, array $weights, string $testCode): string
    {
        return match (true) {
            $weights['summative'] > 0 && $average === null => 'Belum ada nilai sumatif',
            $weights['mid_test'] > 0 && $midTest === null => 'Nilai STS belum diisi',
            $weights['final_test'] > 0 && $finalTest === null => "Nilai {$testCode} belum diisi",
            default => 'Lengkap',
        };
    }
}
