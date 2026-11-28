<?php

declare(strict_types=1);

namespace App\Support\Website;

/**
 * Jenis blok penyusun halaman situs (paritas 12 blok "Desain Halaman" aplikasi lama). Halaman disimpan
 * sebagai daftar blok berisi teks/tautan/path gambar, lalu dirender oleh templat situs. Tidak ada HTML,
 * CSS, atau JavaScript bebas, sehingga isi halaman tidak bisa menyisipkan skrip.
 */
final class Blocks
{
    /**
     * Skema per jenis: label untuk editor dan daftar isian (key => [label, tipe]).
     * Tipe isian: text, textarea (Markdown sederhana), image (path disk publik), url, select:opsi1|opsi2.
     *
     * @var array<string, array{label: string, hint: string, fields: array<string, array{0: string, 1: string}>}>
     */
    public const TYPES = [
        'hero' => ['label' => 'Pembuka halaman', 'hint' => 'Judul besar, kalimat pengantar, foto, dan satu tombol.', 'fields' => [
            'title' => ['Judul', 'text'], 'subtitle' => ['Kalimat pengantar', 'textarea'], 'image' => ['Foto', 'image'],
            'button_text' => ['Teks tombol', 'text'], 'button_url' => ['Tautan tombol', 'url'],
        ]],
        'two_col' => ['label' => 'Teks dan foto berdampingan', 'hint' => 'Mis. sejarah sekolah dengan foto gedung.', 'fields' => [
            'title' => ['Judul', 'text'], 'text' => ['Isi', 'textarea'], 'image' => ['Foto', 'image'],
            'image_side' => ['Letak foto', 'select:right|left'],
        ]],
        'vision_mission' => ['label' => 'Visi & misi', 'hint' => 'Satu visi dan daftar misi (satu misi per baris).', 'fields' => [
            'vision' => ['Visi', 'textarea'], 'missions' => ['Misi (satu per baris)', 'textarea'],
        ]],
        'panel' => ['label' => 'Panel berlatar foto', 'hint' => 'Judul dan teks pendek di atas foto lebar.', 'fields' => [
            'image' => ['Foto latar', 'image'], 'title' => ['Judul', 'text'], 'text' => ['Teks', 'textarea'],
            'align' => ['Perataan teks', 'select:left|center'],
        ]],
        'cta' => ['label' => 'Ajakan bertindak', 'hint' => 'Pita berwarna dengan satu tombol, mis. ajakan mendaftar.', 'fields' => [
            'title' => ['Judul', 'text'], 'subtitle' => ['Keterangan', 'text'],
            'button_text' => ['Teks tombol', 'text'], 'button_url' => ['Tautan tombol', 'url'],
        ]],
        'divider' => ['label' => 'Garis pemisah', 'hint' => 'Memberi jeda antarbagian.', 'fields' => []],
        'heading' => ['label' => 'Judul bagian', 'hint' => 'Judul untuk bagian berikutnya.', 'fields' => [
            'text' => ['Judul', 'text'], 'level' => ['Ukuran', 'select:h2|h3'],
        ]],
        'paragraph' => ['label' => 'Paragraf', 'hint' => 'Teks bebas. **tebal**, *miring*, [tautan](https://...), daftar dengan "- ".', 'fields' => [
            'text' => ['Isi', 'textarea'],
        ]],
        'image' => ['label' => 'Foto', 'hint' => 'Satu foto dengan keterangan.', 'fields' => [
            'image' => ['Foto', 'image'], 'caption' => ['Keterangan', 'text'],
        ]],
        'button' => ['label' => 'Tombol tautan', 'hint' => 'Satu tombol ke halaman atau berkas.', 'fields' => [
            'text' => ['Teks tombol', 'text'], 'url' => ['Tautan', 'url'],
        ]],
        'welcome' => ['label' => 'Sambutan pimpinan', 'hint' => 'Nama, jabatan, foto, dan isi sambutan.', 'fields' => [
            'name' => ['Nama', 'text'], 'role' => ['Jabatan', 'text'], 'photo' => ['Foto', 'image'], 'message' => ['Isi sambutan', 'textarea'],
        ]],
        'contact' => ['label' => 'Kontak & peta', 'hint' => 'Alamat, telepon, email, dan peta Google Maps.', 'fields' => [
            'address' => ['Alamat', 'textarea'], 'phone' => ['Telepon', 'text'], 'email' => ['Email', 'text'],
            'map_url' => ['Tautan sematan Google Maps (https://www.google.com/maps/embed?...)', 'url'],
        ]],
    ];

    /** Batas panjang per tipe isian. */
    private const MAX = ['text' => 200, 'textarea' => 6000, 'url' => 500, 'image' => 255];

    /**
     * Bersihkan daftar blok dari editor: hanya jenis dan isian yang dikenal, panjang dibatasi,
     * tautan hanya http(s)/relatif/mailto/tel, sematan peta hanya dari Google Maps.
     *
     * @param  array<mixed>  $raw
     * @return list<array<string, string>>
     */
    public static function sanitize(array $raw): array
    {
        $blocks = [];
        foreach (array_slice($raw, 0, 60) as $block) {
            if (! is_array($block) || ! isset(self::TYPES[$block['type'] ?? ''])) {
                continue;
            }
            $type = (string) $block['type'];
            $clean = ['type' => $type];
            foreach (self::TYPES[$type]['fields'] as $key => [, $kind]) {
                $value = is_scalar($block[$key] ?? null) ? trim((string) $block[$key]) : '';
                if (str_starts_with($kind, 'select:')) {
                    $options = explode('|', substr($kind, 7));
                    $value = in_array($value, $options, true) ? $value : $options[0];
                } else {
                    $value = mb_substr($value, 0, self::MAX[$kind] ?? 200);
                }
                if ($kind === 'url' && $value !== '' && ! self::safeUrl($value, $key === 'map_url')) {
                    $value = '';
                }
                if ($kind === 'image' && ($value !== '' && ! preg_match('#^website/[A-Za-z0-9/_.-]+$#', $value))) {
                    $value = '';
                }
                $clean[$key] = $value;
            }
            $blocks[] = $clean;
        }

        return $blocks;
    }

    public static function safeUrl(string $url, bool $mapEmbed = false): bool
    {
        if ($mapEmbed) {
            return (bool) preg_match('#^https://(www\.)?google\.com/maps/embed\?#', $url);
        }

        return (bool) preg_match('#^(https?://|/(?!/)|mailto:|tel:|\#)#i', $url);
    }
}
