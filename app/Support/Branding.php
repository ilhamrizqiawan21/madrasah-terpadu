<?php

declare(strict_types=1);

namespace App\Support;

/**
 * URL logo/favicon sekolah dari pengaturan, dengan cadangan aset bawaan bila belum diunggah.
 */
final class Branding
{
    /**
     * URL publik logo/favicon. Parameter `v` berubah setiap berkas diganti,
     * sehingga cache browser yang panjang tetap aman.
     */
    public static function assetUrl(string $asset, ?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        return AppUrl::routePath('branding.show', [
            'asset' => $asset,
            'v' => substr(hash('sha256', $path), 0, 10),
        ]);
    }
}
