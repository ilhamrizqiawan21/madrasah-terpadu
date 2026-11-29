<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setelah keluar, muat ulang penuh ke halaman Masuk. Tanpa ini Inertia mengikuti redirect ke `/`
 * (situs publik berbasis Blade) dan menampilkannya sebagai jendela di atas dasbor.
 */
final class LogoutResponse implements LogoutResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return new JsonResponse('', 204);
        }

        return Inertia::location(route('login'));
    }
}
