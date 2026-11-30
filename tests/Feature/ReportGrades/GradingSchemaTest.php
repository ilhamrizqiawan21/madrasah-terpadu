<?php

declare(strict_types=1);

use App\Enums\ReportTerm;
use App\Models\AssessmentScope;
use App\Models\GradingConfig;
use App\Models\Student;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use Illuminate\Database\QueryException;

test('pengaturan nilai baru memakai KKTP 70 dan bobot bawaan rapor STS 50:50', function (): void {
    $assignment = TeachingAssignment::factory()->create();
    $config = GradingConfig::query()->create(['teaching_assignment_id' => $assignment->id]);

    expect($config->refresh()->kktp)->toBe(70)
        ->and($config->mid_weight_summative)->toBe(50)
        ->and($config->mid_weight_test)->toBe(50)
        ->and($config->final_weight_mid_test)->toBe(0);
});

test('nilai sumatif kosong tersimpan sebagai kosong dan satu siswa hanya punya satu nilai per lingkup materi', function (): void {
    $assignment = TeachingAssignment::factory()->create();
    $student = Student::factory()->create();
    $scope = AssessmentScope::query()->create([
        'teaching_assignment_id' => $assignment->id, 'sequence' => 1, 'summary' => 'Bersuci', 'kktp' => 70,
    ]);

    $score = SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $student->id, 'score' => null]);
    expect($score->refresh()->score)->toBeNull();

    expect(fn () => SummativeScore::query()->create(['assessment_scope_id' => $scope->id, 'student_id' => $student->id, 'score' => 80]))
        ->toThrow(QueryException::class);
});

test('nilai tes STS dan SAS satu siswa tersimpan terpisah', function (): void {
    $assignment = TeachingAssignment::factory()->create();
    $student = Student::factory()->create();

    TestScore::query()->create(['teaching_assignment_id' => $assignment->id, 'student_id' => $student->id, 'term' => ReportTerm::Mid, 'score' => 80]);
    TestScore::query()->create(['teaching_assignment_id' => $assignment->id, 'student_id' => $student->id, 'term' => ReportTerm::Final, 'score' => 90.5]);

    expect(TestScore::query()->where('term', ReportTerm::Final->value)->value('score'))->toBe('90.50');
});
