<?php

declare(strict_types=1);

namespace App\Domain\Quran;

use InvalidArgumentException;

/**
 * Nilai Praktik Ibadah (PIB): nilai = 90 − jumlah kesalahan.
 * Kesalahan dibatasi 0–90 supaya nilai tidak pernah negatif. Ubah konstanta di sini
 * bila sekolah memakai skala lain; jangan menghitung nilai PIB di tempat lain.
 */
final class PibScore
{
    public const MAX_SCORE = 90;

    public const MIN_MISTAKES = 0;

    public const MAX_MISTAKES = 90;

    public static function calculate(int $mistakes): int
    {
        if ($mistakes < self::MIN_MISTAKES || $mistakes > self::MAX_MISTAKES) {
            throw new InvalidArgumentException('Jumlah kesalahan PIB harus antara 0 sampai 90.');
        }

        return self::MAX_SCORE - $mistakes;
    }
}
