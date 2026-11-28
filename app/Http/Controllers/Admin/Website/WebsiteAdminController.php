<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Website;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\User;
use App\Services\Website\WebsiteManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;

/**
 * Dasar controller Website Sekolah: aktor, toast, paginasi, dan opsi unit.
 */
abstract class WebsiteAdminController extends Controller
{
    public function __construct(protected readonly WebsiteManager $manager) {}

    protected function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Opsi "Semua unit"/"Menu utama" dikirim sebagai 0 (Select tidak menerima nilai kosong). */
    protected function nullZero(Request $request, string ...$keys): void
    {
        foreach ($keys as $key) {
            if (in_array((string) $request->input($key), ['0', ''], true)) {
                $request->merge([$key => null]);
            }
        }
    }

    protected function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  LengthAwarePaginator<int, T>  $paginator
     * @param  callable(T): array<string, mixed>  $map
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>}
     */
    protected function rows(LengthAwarePaginator $paginator, callable $map): array
    {
        return [
            'data' => array_values(array_map($map, $paginator->items())),
            'meta' => [
                'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(),
                'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(),
            ],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function unitOptions(): array
    {
        return array_values(Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->all());
    }

    /**
     * @param  array<string, string>  $map
     * @return list<array{value: string, label: string}>
     */
    protected function options(array $map): array
    {
        return array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys($map), $map);
    }
}
