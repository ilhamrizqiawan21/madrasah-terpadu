<?php

declare(strict_types=1);

namespace App\Support\Website;

use League\CommonMark\CommonMarkConverter;

/**
 * Markdown sederhana untuk isi berita dan blok teks. HTML mentah dibuang dan tautan berbahaya
 * (javascript:, data:) ditolak, sehingga isi dari admin aman ditampilkan di situs publik.
 */
final class Markdown
{
    private static ?CommonMarkConverter $converter = null;

    public static function toHtml(?string $text): string
    {
        if ($text === null || trim($text) === '') {
            return '';
        }
        self::$converter ??= new CommonMarkConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ]);

        return (string) self::$converter->convert($text);
    }

    /** Ringkasan teks polos untuk kartu berita dan meta deskripsi. */
    public static function excerpt(?string $text, int $length = 160): string
    {
        $plain = trim((string) preg_replace('/\s+/', ' ', strip_tags(self::toHtml($text))));

        return mb_strlen($plain) > $length ? rtrim(mb_substr($plain, 0, $length - 1)).'…' : $plain;
    }
}
