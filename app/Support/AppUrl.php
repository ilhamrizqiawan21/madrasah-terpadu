<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Mengubah nama rute menjadi path relatif terhadap root origin (termasuk subdirektori
 * pada APP_URL seperti `/madrasah-terpadu`), bukan `route(..., absolute: false)` yang
 * membuang prefix subdirektori dan memicu 404 saat aplikasi berjalan di subpath.
 */
final class AppUrl
{
    public static function routePath(string $name, mixed $parameters = []): string
    {
        $url = route($name, $parameters, absolute: true);
        $path = parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        $result = is_string($path) && $path !== '' ? $path : '/';

        if (is_string($query) && $query !== '') {
            $result .= '?'.$query;
        }

        return $result;
    }
}
