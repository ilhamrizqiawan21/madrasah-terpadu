<?php

declare(strict_types=1);

namespace App\Support;

/** Angka rupiah ke kata-kata Bahasa Indonesia untuk bukti kas, mis. 1.250.000 → "satu juta dua ratus lima puluh ribu rupiah". */
final class Terbilang
{
    private const array WORDS = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    public static function rupiah(int $amount): string
    {
        return match (true) {
            $amount === 0 => 'nol rupiah',
            $amount < 0 => 'minus '.self::rupiah(-$amount),
            default => trim(self::words($amount)).' rupiah',
        };
    }

    private static function words(int $n): string
    {
        return match (true) {
            $n <= 0 => '',
            $n < 12 => ' '.self::WORDS[$n],
            $n < 20 => self::words($n - 10).' belas',
            $n < 100 => self::words(intdiv($n, 10)).' puluh'.self::words($n % 10),
            $n < 200 => ' seratus'.self::words($n - 100),
            $n < 1000 => self::words(intdiv($n, 100)).' ratus'.self::words($n % 100),
            $n < 2000 => ' seribu'.self::words($n - 1000),
            $n < 1_000_000 => self::words(intdiv($n, 1000)).' ribu'.self::words($n % 1000),
            $n < 1_000_000_000 => self::words(intdiv($n, 1_000_000)).' juta'.self::words($n % 1_000_000),
            $n < 1_000_000_000_000 => self::words(intdiv($n, 1_000_000_000)).' miliar'.self::words($n % 1_000_000_000),
            default => self::words(intdiv($n, 1_000_000_000_000)).' triliun'.self::words($n % 1_000_000_000_000),
        };
    }
}
