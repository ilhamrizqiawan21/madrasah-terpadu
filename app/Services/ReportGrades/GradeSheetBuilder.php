<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Domain\Grading\AchievementResolver;
use App\Domain\Grading\CompetencyDescriber;
use App\Domain\Grading\GradeCalculator;
use App\Enums\ReportTerm;
use App\Enums\Semester;
use App\Enums\StudentStatus;
use App\Models\AssessmentScope;
use App\Models\CompetencyOverride;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\GradingConfig;
use App\Models\ReportLock;
use App\Models\Student;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use Illuminate\Support\Collection;

/**
 * Lembar nilai satu penugasan untuk satu jenis rapor (ADR-043): dipakai halaman guru,
 * ekspor format RDM, cetak rapor, dan leger. Kueri tetap, tidak bergantung jumlah siswa.
 *
 * @phpstan-type ScopeRow array{id: int, sequence: int, summary: string, kktp: int, include_in_mid: bool, learning_objective_id: int|null, counted: bool}
 * @phpstan-type StudentRow array{student_id: int, nis: string, nisn: string|null, name: string, scores: array<int, string|null>, mid_test: string|null, final_test: string|null, average: string|null, report_score: int|null, achievement: string|null, achievement_label: string|null, description: string|null, description_edited: bool, status: string}
 * @phpstan-type Sheet array{config: array<string, int>, weights: array{summative: int, mid_test: int, final_test: int}, scopes: list<ScopeRow>, students: list<StudentRow>, submitted_at: string|null, locked: bool, complete: bool}
 */
final class GradeSheetBuilder
{
    /** @return Sheet */
    public function build(TeachingAssignment $assignment, ReportTerm $term): array
    {
        $config = $this->config($assignment);
        $semester = $assignment->academicYear()->value('semester');
        $testCode = $term->code(is_string($semester) ? Semester::tryFrom($semester) : null);
        $weights = $this->weights($config, $term);

        $scopes = AssessmentScope::query()
            ->where('teaching_assignment_id', $assignment->id)
            ->orderBy('sequence')
            ->get();
        $counted = $scopes->filter(fn (AssessmentScope $s): bool => $term === ReportTerm::Final || $s->include_in_mid);

        /** @var Collection<int, Collection<int, SummativeScore>> $summative */
        $summative = SummativeScore::query()
            ->whereIn('assessment_scope_id', $scopes->pluck('id'))
            ->get(['assessment_scope_id', 'student_id', 'score'])
            ->groupBy('student_id');

        /** @var Collection<int, Collection<int, TestScore>> $tests */
        $tests = TestScore::query()
            ->where('teaching_assignment_id', $assignment->id)
            ->get(['student_id', 'term', 'score'])
            ->groupBy('student_id');

        $overrides = CompetencyOverride::query()
            ->where('teaching_assignment_id', $assignment->id)
            ->where('term', $term->value)
            ->pluck('description', 'student_id');

        $students = [];
        foreach ($this->students($assignment) as $student) {
            $byScope = ($summative->get($student->id) ?? collect())->pluck('score', 'assessment_scope_id');
            $byTerm = ($tests->get($student->id) ?? collect())->mapWithKeys(fn (TestScore $t): array => [$t->term->value => $t->score]);
            $midTest = $byTerm->get(ReportTerm::Mid->value);
            $finalTest = $byTerm->get(ReportTerm::Final->value);

            $average = GradeCalculator::average($counted->map(fn (AssessmentScope $s): ?string => $byScope->get($s->id)));
            $score = GradeCalculator::round(GradeCalculator::weighted([
                ['score' => $average, 'weight' => $weights['summative']],
                ['score' => $midTest, 'weight' => $weights['mid_test']],
                ['score' => $finalTest, 'weight' => $weights['final_test']],
            ]));
            $achievement = AchievementResolver::resolve($score, $config['kktp']);
            $override = $overrides->get($student->id);

            $students[] = [
                'student_id' => $student->id,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'name' => $student->name,
                'scores' => $scopes->mapWithKeys(fn (AssessmentScope $s): array => [$s->id => $byScope->get($s->id)])->all(),
                'mid_test' => $midTest,
                'final_test' => $finalTest,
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

        $submission = GradeSubmission::query()
            ->where('teaching_assignment_id', $assignment->id)
            ->where('term', $term->value)
            ->first();

        return [
            'config' => $config,
            'weights' => $weights,
            'scopes' => array_values($scopes->map(fn (AssessmentScope $s): array => [
                'id' => $s->id,
                'sequence' => $s->sequence,
                'summary' => $s->summary,
                'kktp' => $s->kktp,
                'include_in_mid' => $s->include_in_mid,
                'learning_objective_id' => $s->learning_objective_id,
                'counted' => $term === ReportTerm::Final || $s->include_in_mid,
            ])->all()),
            'students' => $students,
            'submitted_at' => $submission?->submitted_at->toIso8601String(),
            'locked' => ReportLock::query()->where('classroom_id', $assignment->classroom_id)->where('term', $term->value)->exists(),
            'complete' => $students !== [] && collect($students)->every(fn (array $s): bool => $s['report_score'] !== null),
        ];
    }

    /** @return array<string, int> */
    public function config(TeachingAssignment $assignment): array
    {
        $stored = GradingConfig::query()->where('teaching_assignment_id', $assignment->id)->first();

        return $stored === null
            ? GradingConfig::DEFAULTS
            : array_map(fn (string $key): int => (int) $stored->getAttribute($key), array_combine(array_keys(GradingConfig::DEFAULTS), array_keys(GradingConfig::DEFAULTS)));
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
            ->whereHas('student', fn ($q) => $q->where('status', StudentStatus::Active->value))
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
