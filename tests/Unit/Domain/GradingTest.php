<?php

declare(strict_types=1);

use App\Domain\Grading\AchievementResolver;
use App\Domain\Grading\CompetencyDescriber;
use App\Domain\Grading\GradeCalculator;
use App\Enums\Achievement;

/**
 * Contoh uji dari rapor-sts docs/07-CALCULATION.md §6 (ADR-043).
 *
 * @param  list<int|float|null>  $scopes
 */
function reportScore(array $scopes, int|float|null $test, int $weightSummative, int $weightTest): ?int
{
    return GradeCalculator::round(GradeCalculator::weighted([
        ['score' => GradeCalculator::average($scopes), 'weight' => $weightSummative],
        ['score' => $test, 'weight' => $weightTest],
    ]));
}

it('menghitung nilai rapor sesuai contoh uji E1 sampai E11', function (array $scopes, int|float|null $test, int $ws, int $wt, ?int $expected, ?Achievement $achievement): void {
    $score = reportScore($scopes, $test, $ws, $wt);

    expect($score)->toBe($expected)
        ->and(AchievementResolver::resolve($score, 70))->toBe($achievement);
})->with([
    'E1' => [[85, 82, 85], 80, 50, 50, 82, Achievement::Good],
    'E2' => [[92, 90, 94], 90, 50, 50, 91, Achievement::VeryGood],
    'E3' => [[78, 70, 74], 70, 50, 50, 72, Achievement::Fair],
    'E4' => [[80, 85], 77, 60, 40, 80, Achievement::Good],
    'E5' => [[80, 85], null, 50, 50, null, null],
    'E6' => [[83, 86], null, 50, 0, 85, Achievement::Good],
    'E7' => [[80, null, 90], 85, 50, 50, 85, Achievement::Good],
    'E8' => [[79, 80], null, 50, 0, 80, Achievement::Good],
    'E9' => [[79, 79.98], null, 50, 0, 79, Achievement::Fair],
    'E10' => [[], 90, 50, 50, null, null],
    'E11' => [[70, 80], 60, 0, 100, 60, Achievement::NotAchieved],
]);

it('menghitung rapor akhir semester dengan tiga komponen berbobot', function (): void {
    $score = GradeCalculator::weighted([
        ['score' => '80', 'weight' => 40],
        ['score' => '70', 'weight' => 20],
        ['score' => '90', 'weight' => 40],
    ]);

    expect(GradeCalculator::round($score))->toBe(82);
});

it('menolak bobot yang semuanya nol', function (): void {
    GradeCalculator::weighted([['score' => '80', 'weight' => 0], ['score' => '70', 'weight' => 0]]);
})->throws(InvalidArgumentException::class);

it('menentukan predikat dengan KKTP 75 sesuai batas rapor-sts', function (int $score, Achievement $expected): void {
    expect(AchievementResolver::resolve($score, 75))->toBe($expected);
})->with([
    [74, Achievement::NotAchieved],
    [75, Achievement::Fair],
    [83, Achievement::Fair],
    [84, Achievement::Good],
    [91, Achievement::Good],
    [92, Achievement::VeryGood],
]);

it('menampilkan rentang predikat bulat untuk KKTP 70 dan 75', function (): void {
    expect(array_map(fn (array $i): array => [$i['min'], $i['max']], AchievementResolver::intervals(70)))
        ->toBe([[0, 69], [70, 79], [80, 89], [90, 100]])
        ->and(array_map(fn (array $i): array => [$i['min'], $i['max']], AchievementResolver::intervals(75)))
        ->toBe([[0, 74], [75, 83], [84, 91], [92, 100]]);
});

it('menyusun deskripsi D1 tanpa kalimat bimbingan', function (): void {
    $text = CompetencyDescriber::describe(Achievement::Good, [
        ['sequence' => 1, 'summary' => 'menganalisis tata cara bersuci dari hadas dan najis', 'kktp' => 70, 'score' => 85],
        ['sequence' => 2, 'summary' => 'mempraktikkan wudu', 'kktp' => 70, 'score' => 82],
    ]);

    expect($text)->toBe('Menunjukkan penguasaan yang baik dalam menganalisis tata cara bersuci dari hadas dan najis.');
});

it('menyusun deskripsi D2 dengan lingkup materi di bawah KKTP', function (): void {
    $text = CompetencyDescriber::describe(Achievement::Fair, [
        ['sequence' => 1, 'summary' => 'mengidentifikasi macam-macam najis.', 'kktp' => 70, 'score' => 78],
        ['sequence' => 2, 'summary' => 'menyucikan najis', 'kktp' => 70, 'score' => 66],
    ]);

    expect($text)->toBe('Menunjukkan penguasaan yang cukup baik dalam mengidentifikasi macam-macam najis. Perlu bimbingan dalam menyucikan najis.');
});

it('memakai deskripsi timpaan guru dan tidak membuat deskripsi tanpa nilai', function (): void {
    $scopes = [['sequence' => 1, 'summary' => 'membaca', 'kktp' => 70, 'score' => 90]];

    expect(CompetencyDescriber::describe(Achievement::VeryGood, $scopes, '  Teks guru. '))->toBe('Teks guru.')
        ->and(CompetencyDescriber::describe(null, $scopes))->toBeNull()
        ->and(CompetencyDescriber::describe(Achievement::Good, [['sequence' => 1, 'summary' => 'x', 'kktp' => 70, 'score' => null]]))->toBeNull();
});
