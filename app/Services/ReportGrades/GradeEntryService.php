<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\ReportTerm;
use App\Models\AssessmentScope;
use App\Models\Assignment;
use App\Models\CompetencyOverride;
use App\Models\GradeSubmission;
use App\Models\GradingConfig;
use App\Models\ReportLock;
use App\Models\Student;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penulisan nilai rapor oleh guru (ADR-043, T-1802). Nilai yang sudah dikirim tidak bisa
 * diubah sampai kiriman dibuka; lingkup materi STS ikut terkunci oleh kiriman STS.
 */
final class GradeEntryService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly GradeSheetBuilder $sheets,
    ) {}

    /**
     * @param  array<string, int>  $data
     */
    public function saveConfig(User $actor, TeachingAssignment $assignment, array $data): GradingConfig
    {
        // Kiriman STS mengunci KKTP & bobot STS; bobot rapor akhir tetap bisa diatur sampai rapor akhir dikirim.
        $submitted = $this->submittedTerms($assignment);
        $current = $this->sheets->config($assignment);
        $changed = array_keys(array_filter(GradingConfig::DEFAULTS, fn (int $v, string $key): bool => ($data[$key] ?? $current[$key]) !== $current[$key], ARRAY_FILTER_USE_BOTH));
        if (in_array(ReportTerm::Final, $submitted, true) && $changed !== []) {
            throw ValidationException::withMessages(['config' => 'Nilai rapor akhir sudah dikirim; KKTP dan bobot tidak bisa diubah. Minta wali kelas membatalkan kiriman.']);
        }
        if (in_array(ReportTerm::Mid, $submitted, true) && array_intersect($changed, ['kktp', 'mid_weight_summative', 'mid_weight_test']) !== []) {
            throw ValidationException::withMessages(['config' => 'Nilai STS sudah dikirim; KKTP dan bobot STS tidak bisa diubah. Bobot rapor akhir tetap bisa diatur.']);
        }
        if ($data['mid_weight_summative'] + $data['mid_weight_test'] === 0
            || $data['final_weight_summative'] + $data['final_weight_mid_test'] + $data['final_weight_final_test'] === 0) {
            throw ValidationException::withMessages(['config' => 'Minimal satu bobot di setiap jenis rapor harus lebih dari nol.']);
        }

        return DB::transaction(function () use ($actor, $assignment, $data): GradingConfig {
            $before = $this->sheets->config($assignment);
            $config = GradingConfig::query()->updateOrCreate(
                ['teaching_assignment_id' => $assignment->id],
                array_intersect_key($data, GradingConfig::DEFAULTS),
            );
            $this->audit->record('grading_config.updated', $config, $before, array_intersect_key($data, GradingConfig::DEFAULTS), $actor->id);

            return $config;
        });
    }

    /**
     * @param  array{summary: string, kktp: int, include_in_mid: bool, learning_objective_id: int|null}  $data
     */
    public function addScope(User $actor, TeachingAssignment $assignment, array $data): AssessmentScope
    {
        $this->guardScope($assignment, $data['include_in_mid']);

        return DB::transaction(function () use ($actor, $assignment, $data): AssessmentScope {
            $next = (int) AssessmentScope::query()->where('teaching_assignment_id', $assignment->id)->lockForUpdate()->max('sequence') + 1;
            $scope = AssessmentScope::query()->create([...$data, 'teaching_assignment_id' => $assignment->id, 'sequence' => $next]);
            $this->audit->record('assessment_scope.created', $scope, null, [...$data, 'sequence' => $next], $actor->id);

            return $scope;
        });
    }

    /**
     * @param  array{summary: string, kktp: int, include_in_mid: bool, learning_objective_id: int|null}  $data
     */
    public function updateScope(User $actor, AssessmentScope $scope, array $data): AssessmentScope
    {
        $assignment = $scope->teachingAssignment;
        $this->guardScope($assignment, $scope->include_in_mid);
        $this->guardScope($assignment, $data['include_in_mid']);

        return DB::transaction(function () use ($actor, $scope, $data): AssessmentScope {
            $before = $scope->only(['summary', 'kktp', 'include_in_mid', 'learning_objective_id']);
            $scope->update($data);
            $this->audit->record('assessment_scope.updated', $scope, $before, $data, $actor->id);

            return $scope;
        });
    }

    /**
     * Tambah atau ubah lingkup materi beserta nilainya dalam satu langkah (modal "Tambah Nilai" rapor-sts).
     *
     * @param  array{summary: string, kktp: int, include_in_mid: bool, learning_objective_id: int|null}  $data
     * @param  array<int, int|float|string|null>  $scores  nilai per student_id
     */
    public function saveScopeWithScores(User $actor, TeachingAssignment $assignment, ?AssessmentScope $scope, array $data, array $scores): AssessmentScope
    {
        return DB::transaction(function () use ($actor, $assignment, $scope, $data, $scores): AssessmentScope {
            $scope = $scope === null ? $this->addScope($actor, $assignment, $data) : $this->updateScope($actor, $scope, $data);
            $entries = [];
            foreach ($scores as $studentId => $value) {
                $entries[] = ['student_id' => (int) $studentId, 'scores' => [$scope->id => $value]];
            }
            $this->saveScores($actor, $assignment, $data['include_in_mid'] ? ReportTerm::Mid : ReportTerm::Final, $entries);

            return $scope;
        });
    }

    public function deleteScope(User $actor, AssessmentScope $scope): void
    {
        $assignment = $scope->teachingAssignment;
        $this->guardScope($assignment, $scope->include_in_mid);

        DB::transaction(function () use ($actor, $scope, $assignment): void {
            $this->audit->record('assessment_scope.deleted', $scope, [
                ...$scope->only(['sequence', 'summary', 'kktp']),
                'scores' => $scope->scores()->whereNotNull('score')->count(),
            ], null, $actor->id);
            $sequence = $scope->sequence;
            Assignment::query()->where('report_scope_id', $scope->id)->update(['count_in_report' => false]);
            $scope->delete();

            // Urutan dirapatkan agar LM ke-n tetap sama dengan sheet "SUM n" di template RDM.
            AssessmentScope::query()
                ->where('teaching_assignment_id', $assignment->id)
                ->where('sequence', '>', $sequence)
                ->orderBy('sequence')
                ->get()
                ->each(fn (AssessmentScope $s) => $s->update(['sequence' => $s->sequence - 1]));
        });
    }

    /**
     * Simpan matriks nilai satu tab. Hanya sel yang berubah yang ditulis; sel terkunci
     * yang ikut terkirim tanpa perubahan diabaikan.
     *
     * Kunci `test` boleh tidak ada (halaman Sumatif hanya mengirim nilai LM).
     *
     * @param  list<array{student_id: int, scores: array<int|string, int|float|string|null>, test?: int|float|string|null}>  $entries
     */
    public function saveScores(User $actor, TeachingAssignment $assignment, ReportTerm $term, array $entries): int
    {
        $rosterIds = $this->sheets->students($assignment)->pluck('id')->all();
        $scopes = AssessmentScope::query()->where('teaching_assignment_id', $assignment->id)->get()->keyBy('id');
        $submitted = $this->submittedTerms($assignment);
        $fromTask = Assignment::query()->whereIn('report_scope_id', $scopes->keys())->pluck('title', 'report_scope_id');

        $existingScores = SummativeScore::query()
            ->whereIn('assessment_scope_id', $scopes->keys())
            ->get(['assessment_scope_id', 'student_id', 'score'])
            ->mapWithKeys(fn (SummativeScore $s): array => ["{$s->assessment_scope_id}:{$s->student_id}" => $s->score]);
        $existingTests = TestScore::query()
            ->where('teaching_assignment_id', $assignment->id)
            ->where('term', $term->value)
            ->pluck('score', 'student_id');

        $now = now();
        $summativeRows = [];
        $testRows = [];

        foreach ($entries as $entry) {
            if (! in_array($entry['student_id'], $rosterIds, true)) {
                throw ValidationException::withMessages(['entries' => 'Ada siswa yang bukan anggota aktif rombel ini.']);
            }

            foreach ($entry['scores'] as $scopeId => $value) {
                $scope = $scopes->get((int) $scopeId);
                if ($scope === null) {
                    throw ValidationException::withMessages(['entries' => 'Lingkup materi tidak ditemukan pada penugasan ini.']);
                }
                $value = $this->normalize($value);
                if ($value === $this->normalize($existingScores->get("{$scope->id}:{$entry['student_id']}"))) {
                    continue;
                }
                if ($fromTask->has($scope->id)) {
                    throw ValidationException::withMessages(['entries' => "SUM {$scope->sequence} berasal dari tugas \"{$fromTask->get($scope->id)}\"; ubah nilainya lewat penilaian tugas."]);
                }
                if ($this->scopeLocked($scope, $submitted)) {
                    throw ValidationException::withMessages(['entries' => "Nilai SUM {$scope->sequence} sudah dikirim dan tidak bisa diubah."]);
                }
                $summativeRows[] = ['assessment_scope_id' => $scope->id, 'student_id' => $entry['student_id'], 'score' => $value, 'created_at' => $now, 'updated_at' => $now];
            }

            if (! array_key_exists('test', $entry)) {
                continue;
            }
            $test = $this->normalize($entry['test']);
            if ($test !== $this->normalize($existingTests->get($entry['student_id']))) {
                if (in_array($term, $submitted, true)) {
                    throw ValidationException::withMessages(['entries' => 'Nilai tes sudah dikirim dan tidak bisa diubah.']);
                }
                $testRows[] = ['teaching_assignment_id' => $assignment->id, 'student_id' => $entry['student_id'], 'term' => $term->value, 'score' => $test, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        $changed = count($summativeRows) + count($testRows);
        if ($changed === 0) {
            return 0;
        }

        DB::transaction(function () use ($actor, $assignment, $term, $summativeRows, $testRows): void {
            foreach (array_chunk($summativeRows, 500) as $chunk) {
                SummativeScore::query()->upsert($chunk, ['assessment_scope_id', 'student_id'], ['score', 'updated_at']);
            }
            foreach (array_chunk($testRows, 500) as $chunk) {
                TestScore::query()->upsert($chunk, ['teaching_assignment_id', 'student_id', 'term'], ['score', 'updated_at']);
            }
            $this->audit->record('grades.saved', $assignment, null, [
                'term' => $term->value,
                'summative_cells' => count($summativeRows),
                'test_cells' => count($testRows),
            ], $actor->id);
        });

        return $changed;
    }

    public function saveOverride(User $actor, TeachingAssignment $assignment, Student $student, ReportTerm $term, ?string $description): void
    {
        if (! $this->sheets->students($assignment)->contains('id', $student->id)) {
            abort(404);
        }
        if (in_array($term, $this->submittedTerms($assignment), true)) {
            throw ValidationException::withMessages(['description' => 'Nilai sudah dikirim; deskripsi tidak bisa diubah.']);
        }

        DB::transaction(function () use ($actor, $assignment, $student, $term, $description): void {
            $text = $description === null ? '' : trim($description);
            $key = ['teaching_assignment_id' => $assignment->id, 'student_id' => $student->id, 'term' => $term->value];

            if ($text === '') {
                CompetencyOverride::query()->where($key)->delete();
            } else {
                CompetencyOverride::query()->updateOrCreate($key, ['description' => $text, 'updated_by' => $actor->id]);
            }
            $this->audit->record('competency_override.saved', $assignment, null, [...$key, 'cleared' => $text === ''], $actor->id);
        });
    }

    public function submit(User $actor, TeachingAssignment $assignment, ReportTerm $term): GradeSubmission
    {
        $sheet = $this->sheets->build($assignment, $term);

        if ($sheet['submitted_at'] !== null) {
            throw ValidationException::withMessages(['submit' => 'Nilai sudah dikirim.']);
        }
        if (! $sheet['complete']) {
            $missing = collect($sheet['students'])->where('report_score', null)->count();
            throw ValidationException::withMessages(['submit' => $sheet['students'] === []
                ? 'Belum ada siswa aktif di rombel ini.'
                : "{$missing} siswa belum punya nilai rapor. Lengkapi nilai sebelum mengirim."]);
        }

        return DB::transaction(function () use ($actor, $assignment, $term): GradeSubmission {
            $submission = GradeSubmission::query()->create([
                'teaching_assignment_id' => $assignment->id,
                'term' => $term->value,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
            $this->audit->record('grades.submitted', $assignment, null, ['term' => $term->value], $actor->id);

            return $submission;
        });
    }

    public function reopen(User $actor, TeachingAssignment $assignment, ReportTerm $term): void
    {
        if (ReportLock::query()->where('classroom_id', $assignment->classroom_id)->where('term', $term->value)->exists()) {
            throw ValidationException::withMessages(['submit' => 'Rapor rombel ini sudah dikunci. Buka kunci rombel lebih dulu.']);
        }

        DB::transaction(function () use ($actor, $assignment, $term): void {
            $deleted = GradeSubmission::query()
                ->where('teaching_assignment_id', $assignment->id)
                ->where('term', $term->value)
                ->delete();

            if ($deleted === 0) {
                throw ValidationException::withMessages(['submit' => 'Nilai belum dikirim.']);
            }
            $this->audit->record('grades.reopened', $assignment, null, ['term' => $term->value], $actor->id);
        });
    }

    /** @return list<ReportTerm> */
    public function submittedTerms(TeachingAssignment $assignment): array
    {
        return array_values(GradeSubmission::query()
            ->where('teaching_assignment_id', $assignment->id)
            ->get(['term'])
            ->map(fn (GradeSubmission $s): ReportTerm => $s->term)
            ->all());
    }

    private function guardScope(TeachingAssignment $assignment, bool $includeInMid): void
    {
        $submitted = $this->submittedTerms($assignment);

        if (in_array(ReportTerm::Final, $submitted, true) || ($includeInMid && in_array(ReportTerm::Mid, $submitted, true))) {
            throw ValidationException::withMessages(['scope' => 'Lingkup materi ini sudah dipakai di nilai yang dikirim dan tidak bisa diubah.']);
        }
    }

    /**
     * @param  list<ReportTerm>  $submitted
     */
    private function scopeLocked(AssessmentScope $scope, array $submitted): bool
    {
        return in_array(ReportTerm::Final, $submitted, true)
            || ($scope->include_in_mid && in_array(ReportTerm::Mid, $submitted, true));
    }

    private function normalize(int|float|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }
}
