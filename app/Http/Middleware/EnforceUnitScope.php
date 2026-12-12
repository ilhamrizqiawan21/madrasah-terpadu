<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\UnitScope;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menegakkan cakupan unit di menu keuangan (ADR-050 butir 8) untuk pengguna yang terikat unit:
 * filter `unit` dipaksa ke unitnya, `unit_id` unit lain ditolak, dan model dari URL yang milik
 * unit lain ditolak (IDOR). Pengguna lintas unit (admin, pembina, bendahara yayasan) tidak dibatasi.
 */
final class EnforceUnitScope
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        $bound = UnitScope::boundUnitId($user);
        if ($bound === null) {
            return $next($request);
        }

        foreach (['unit', 'unit_id'] as $key) {
            $value = $request->input($key);
            if ($value !== null && $value !== '' && (int) $value !== $bound) {
                abort(403, 'Anda hanya dapat mengakses data unit Anda sendiri.');
            }
        }

        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            // Model tanpa kolom `unit_id` (mis. Invoice, Payment) dilewati; mode ketat Eloquent melempar galat bila dibaca.
            if ($parameter instanceof Model && array_key_exists('unit_id', $parameter->getAttributes())
                && $parameter->getAttribute('unit_id') !== null
                && (int) $parameter->getAttribute('unit_id') !== $bound) {
                abort(403, 'Anda hanya dapat mengakses data unit Anda sendiri.');
            }
        }

        $request->query->set('unit', (string) $bound);
        if ($request->isMethod('GET')) {
            $request->merge(['unit' => (string) $bound]);
        }

        return $next($request);
    }
}
