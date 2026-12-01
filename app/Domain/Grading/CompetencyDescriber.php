<?php

declare(strict_types=1);

namespace App\Domain\Grading;

use App\Enums\Achievement;

/**
 * Kalimat capaian kompetensi gaya rapor RDM (ADR-043):
 * "Menunjukkan penguasaan yang {predikat} dalam {LM terbaik}. Perlu bimbingan dalam {LM terlemah di bawah KKTP}."
 */
final class CompetencyDescriber
{
    public const int MAX_LENGTH = 300;

    /**
     * @param  list<array{sequence: int, summary: string, kktp: int, score: int|float|string|null}>  $scopes
     */
    public static function describe(?Achievement $achievement, array $scopes, ?string $override = null): ?string
    {
        if ($override !== null && trim($override) !== '') {
            return trim($override);
        }

        $scored = array_values(array_filter($scopes, static fn (array $s): bool => $s['score'] !== null && $s['score'] !== ''));

        if ($achievement === null || $scored === []) {
            return null;
        }

        // Tertinggi dulu; seri → urutan LM terkecil.
        usort($scored, static fn (array $a, array $b): int => [(float) $b['score'], $a['sequence']] <=> [(float) $a['score'], $b['sequence']]);
        $best = $scored[0];
        $sentence = 'Menunjukkan penguasaan yang '.$achievement->descriptorWord().' dalam '.self::clean($best['summary']);

        $weak = array_values(array_filter(
            $scored,
            static fn (array $s): bool => $s['sequence'] !== $best['sequence'] && (float) $s['score'] < $s['kktp'],
        ));

        if ($weak !== []) {
            // Terendah dulu; seri → urutan LM terkecil.
            usort($weak, static fn (array $a, array $b): int => [(float) $a['score'], $a['sequence']] <=> [(float) $b['score'], $b['sequence']]);
            $sentence .= '. Perlu bimbingan dalam '.self::clean($weak[0]['summary']);
        }

        return $sentence.'.';
    }

    /**
     * Ringkasan TP disisipkan di tengah kalimat: huruf awal kata kerja dikecilkan
     * ("Mengenal" → "mengenal"), kecuali singkatan/nama diri (IPA, Al-Qur'an, Allah).
     */
    private static function clean(string $summary): string
    {
        $text = rtrim(trim($summary), '. ');
        $first = mb_substr($text, 0, 1);
        $second = mb_substr($text, 1, 1);
        $properNoun = preg_match('/^(Al-|Allah|Nabi|Rasul|Asmaul)/u', $text) === 1;

        if (! $properNoun && $first !== mb_strtolower($first) && $second === mb_strtolower($second)) {
            $text = mb_strtolower($first).mb_substr($text, 1);
        }

        return $text;
    }
}
