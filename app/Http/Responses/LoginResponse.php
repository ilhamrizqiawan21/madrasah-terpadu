<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Setelah masuk, kembali ke halaman yang tadi diminta hanya bila pengguna ini berhak membukanya.
 * URL tujuan bisa tersisa dari sesi orang lain di browser yang sama (mis. admin keluar, lalu guru
 * masuk); tanpa pengecekan ini guru mendarat di halaman 403.
 */
final class LoginResponse implements LoginResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return new JsonResponse(['two_factor' => false]);
        }

        $home = (string) config('fortify.home', '/dashboard');
        $intended = $request->session()->pull('url.intended');
        $user = $request->user();

        if (is_string($intended) && $user instanceof User && $this->allows($user, $intended, $request)) {
            return redirect()->to($intended);
        }

        return redirect()->to($home);
    }

    private function allows(User $user, string $url, Request $request): bool
    {
        if (parse_url($url, PHP_URL_HOST) !== null && parse_url($url, PHP_URL_HOST) !== $request->getHost()) {
            return false;
        }

        try {
            $route = Route::getRoutes()->match(Request::create($url, 'GET'));
        } catch (Throwable) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            [$name, $args] = array_pad(explode(':', $middleware, 2), 2, '');
            $values = array_filter(explode('|', str_replace(',', '|', $args)));
            if ($name === 'permission' && ! $user->canAny($values)) {
                return false;
            }
            if ($name === 'role' && ! $user->hasAnyRole($values)) {
                return false;
            }
        }

        return true;
    }
}
