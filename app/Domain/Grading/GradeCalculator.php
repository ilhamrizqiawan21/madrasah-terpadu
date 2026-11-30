<?php

declare(strict_types=1);

namespace App\Domain\Grading;

use InvalidArgumentException;

/**
 * Rumus nilai rapor (ADR-043). Semua aritmetika memakai BCMath skala 4 agar
 * 79 dan 79,98 tidak menjadi 79,49000000000001 seperti pada float.
 */
final class GradeCalculator
{
    private const int SCALE = 4;

    /**
     * Rerata nilai sumatif lingkup materi; nilai kosong diabaikan (kosong ≠ 0).
     *
     * @param  iterable<int|float|string|null>  $scores
     * @return numeric-string|null
     */
    public static function average(iterable $scores): ?string
    {
        $sum = '0';
        $count = 0;

        foreach ($scores as $score) {
            if ($score === null || $score === '') {
                continue;
            }
            $sum = bcadd($sum, self::decimal($score), self::SCALE);
            $count++;
        }

        return $count === 0 ? null : bcdiv($sum, (string) $count, self::SCALE);
    }

    /**
     * Rata-rata tertimbang komponen berbobot > 0. Komponen berbobot > 0 yang kosong
     * membuat nilai rapor kosong; komponen berbobot 0 diabaikan walau kosong.
     *
     * @param  list<array{score: int|float|string|null, weight: int}>  $components
     * @return numeric-string|null
     */
    public static function weighted(array $components): ?string
    {
        $numerator = '0';
        $denominator = 0;

        foreach ($components as $component) {
            if ($component['weight'] < 0) {
                throw new InvalidArgumentException('Bobot nilai tidak boleh negatif.');
            }
            if ($component['weight'] === 0) {
                continue;
            }
            if ($component['score'] === null || $component['score'] === '') {
                return null;
            }
            $numerator = bcadd($numerator, bcmul(self::decimal($component['score']), (string) $component['weight'], self::SCALE), self::SCALE);
            $denominator += $component['weight'];
        }

        if ($denominator === 0) {
            throw new InvalidArgumentException('Minimal satu bobot nilai harus lebih dari nol.');
        }

        return bcdiv($numerator, (string) $denominator, self::SCALE);
    }

    /** Bulat ke bilangan bulat, setengah ke atas (79,5 → 80; 79,49 → 79). */
    public static function round(?string $score): ?int
    {
        if ($score === null) {
            return null;
        }

        $value = self::decimal($score);

        return (int) bcadd($value, str_starts_with($value, '-') ? '-0.5' : '0.5', 0);
    }

    /** @return numeric-string */
    private static function decimal(int|float|string $value): string
    {
        $text = is_float($value) ? number_format($value, self::SCALE, '.', '') : trim((string) $value);

        if (! is_numeric($text)) {
            throw new InvalidArgumentException("Nilai \"{$text}\" bukan angka.");
        }

        return $text;
    }
}
