<?php

declare(strict_types=1);

namespace App\Domain\Grading;

use App\Enums\Achievement;

/**
 * Predikat dari nilai bulat dan KKTP (ADR-043): di bawah KKTP = Belum Tercapai, sisa
 * rentang KKTP–100 dibagi tiga sama besar untuk Cukup, Baik, Sangat Baik.
 */
final class AchievementResolver
{
    public static function resolve(?int $score, int $kktp): ?Achievement
    {
        if ($score === null) {
            return null;
        }

        // Dikalikan 3 agar batas pecahan (mis. KKTP 75 → pita 8⅓) dibandingkan tanpa float.
        $scaled = $score * 3;
        $band = 100 - $kktp;

        return match (true) {
            $score < $kktp => Achievement::NotAchieved,
            $scaled < 3 * $kktp + $band => Achievement::Fair,
            $scaled < 3 * $kktp + 2 * $band => Achievement::Good,
            default => Achievement::VeryGood,
        };
    }

    /**
     * Rentang bulat tiap predikat untuk legenda di layar.
     *
     * @return list<array{value: string, label: string, min: int, max: int}>
     */
    public static function intervals(int $kktp): array
    {
        $band = 100 - $kktp;
        $good = $kktp + intdiv($band + 2, 3);
        $veryGood = $kktp + intdiv(2 * $band + 2, 3);

        return [
            ['value' => Achievement::NotAchieved->value, 'label' => Achievement::NotAchieved->label(), 'min' => 0, 'max' => max(0, $kktp - 1)],
            ['value' => Achievement::Fair->value, 'label' => Achievement::Fair->label(), 'min' => $kktp, 'max' => $good - 1],
            ['value' => Achievement::Good->value, 'label' => Achievement::Good->label(), 'min' => $good, 'max' => $veryGood - 1],
            ['value' => Achievement::VeryGood->value, 'label' => Achievement::VeryGood->label(), 'min' => $veryGood, 'max' => 100],
        ];
    }
}
