<?php

declare(strict_types=1);

namespace App\Domain\Grading;

use App\Enums\RemedialCapMode;

/**
 * Aturan hitung nilai dipakai remedial (ADR-051 butir 3 + keputusan klien 2026-12-04).
 *
 * - Mode `tanpa_batas` (bawaan): `applied_score = max(asli, remedial)`.
 * - Mode `kktp`: `applied_score = max(asli, min(remedial, KKTP))`.
 * Nilai tidak pernah turun karena remedial.
 */
final class RemedialScoreCalculator
{
    /**
     * @return numeric-string|null
     */
    public static function appliedScore(
        ?string $originalScore,
        ?string $remedialScore,
        int $kktp,
        RemedialCapMode $capMode = RemedialCapMode::Unlimited,
    ): ?string {
        if ($remedialScore === null) {
            return null;
        }

        $remedial = self::normalize($remedialScore);
        $capped = $remedial;

        if ($capMode === RemedialCapMode::Kktp) {
            $kktpStr = self::normalize((string) $kktp);
            if (bccomp($remedial, $kktpStr, 2) > 0) {
                $capped = $kktpStr;
            }
        }

        if ($originalScore === null) {
            return $capped;
        }

        $original = self::normalize($originalScore);

        return bccomp($capped, $original, 2) >= 0 ? $capped : $original;
    }

    /**
     * Memilih nilai efektif terbesar di antara nilai asli dan seluruh `applied_score` remedial yang dinilai.
     *
     * @param  iterable<string|null>  $appliedScores
     * @return numeric-string|null
     */
    public static function highestEffective(?string $originalScore, iterable $appliedScores): ?string
    {
        $best = $originalScore !== null ? self::normalize($originalScore) : null;

        foreach ($appliedScores as $score) {
            if ($score === null) {
                continue;
            }
            $normalized = self::normalize($score);
            if ($best === null || bccomp($normalized, $best, 2) > 0) {
                $best = $normalized;
            }
        }

        return $best;
    }

    /**
     * @return numeric-string
     */
    public static function normalize(string $value): string
    {
        $clean = trim($value);
        if (! is_numeric($clean)) {
            throw new \InvalidArgumentException("Nilai harus berupa angka: {$value}");
        }

        return bcadd($clean, '0', 2);
    }
}
