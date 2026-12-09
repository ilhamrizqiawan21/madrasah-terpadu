<?php

declare(strict_types=1);

namespace App\Services\Website;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Rilis APK Android yang ditawarkan di situs publik (/aplikasi).
 *
 * Berkas berada di luar public/ (config sekolah.android_app.path) sehingga hanya bisa
 * diambil lewat rute unduhan. Sidik jari SHA-256 berkas dan sertifikat penandatangan
 * ditampilkan agar wali bisa memastikan berkas yang diunduh asli.
 */
class AndroidAppRelease
{
    /**
     * @return array{version: string, package: string, min_android: string, file_name: string, path: string, size: int, sha256: string, cert_sha256: ?string, updated_at: CarbonImmutable}|null
     */
    public function current(): ?array
    {
        $path = (string) config('sekolah.android_app.path');
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $size = (int) filesize($path);
        $mtime = (int) filemtime($path);
        if ($size === 0) {
            return null;
        }

        $version = (string) config('sekolah.android_app.version');
        $package = (string) config('sekolah.android_app.package');
        $sha256 = Cache::rememberForever(
            'android_app.sha256.'.md5($path.'|'.$size.'|'.$mtime),
            fn (): string => (string) hash_file('sha256', $path),
        );

        return [
            'version' => $version,
            'package' => $package,
            'min_android' => (string) config('sekolah.android_app.min_android'),
            'file_name' => 'MadrasahTerpadu-'.preg_replace('/[^0-9A-Za-z.]/', '', $version).'.apk',
            'path' => $path,
            'size' => $size,
            'sha256' => $sha256,
            'cert_sha256' => $this->certificateFingerprint($package),
            'updated_at' => CarbonImmutable::createFromTimestamp($mtime),
        ];
    }

    /** Sidik jari sertifikat dari assetlinks.json: satu sumber dengan verifikasi TWA. */
    private function certificateFingerprint(string $package): ?string
    {
        $file = public_path('.well-known/assetlinks.json');
        $links = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($links)) {
            return null;
        }

        foreach ($links as $link) {
            if (is_array($link) && ($link['target']['package_name'] ?? null) === $package) {
                $fingerprint = $link['target']['sha256_cert_fingerprints'][0] ?? null;

                return is_string($fingerprint) ? $fingerprint : null;
            }
        }

        return null;
    }
}
