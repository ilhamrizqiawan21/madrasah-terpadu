<?php

declare(strict_types=1);

namespace App\Support\Website;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Simpan foto unggahan situs sebagai WebP (lebar maks. 1920 px) di disk publik. Gambar dibuat ulang
 * dari piksel, sehingga metadata EXIF (termasuk lokasi GPS pada foto anak) ikut terbuang.
 */
final class ImageStore
{
    private const MAX_WIDTH = 1920;

    public static function store(UploadedFile $file, string $directory, string $field = 'image'): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ValidationException::withMessages([$field => 'Berkas ini bukan gambar yang bisa dibaca. Gunakan JPG, PNG, atau WebP.']);
        }

        $width = imagesx($source);
        if ($width > self::MAX_WIDTH) {
            $scaled = imagescale($source, self::MAX_WIDTH);
            imagedestroy($source);
            $source = $scaled === false ? throw ValidationException::withMessages([$field => 'Gambar gagal diperkecil.']) : $scaled;
        }

        ob_start();
        imagewebp($source, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($source);

        $path = trim($directory, '/').'/'.now()->format('Y/m').'/'.Str::lower(Str::random(20)).'.webp';
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path !== null && $path !== '' && str_starts_with($path, 'website/') && ! str_starts_with($path, 'website/contoh/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
