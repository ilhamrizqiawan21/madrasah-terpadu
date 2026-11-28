<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Surah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kesiswaan & Asrama > Daftar Surat Al-Qur'an (master 114 surah).
 */
class SurahController extends Controller
{
    public function index(Request $request): Response
    {
        $juz = $request->integer('juz') ?: null;
        $search = trim($request->string('search')->toString());

        $paginator = Surah::query()
            ->when($juz !== null && $juz >= 1 && $juz <= 30, fn (Builder $q) => $q->where('juz_start', $juz))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('name_latin', 'like', "%{$search}%")
                        ->orWhere('name_arabic', 'like', "%{$search}%");

                    if (ctype_digit($search)) {
                        $sub->orWhere('number', (int) $search);
                    }
                });
            })
            ->orderBy('number')
            ->paginate(30)
            ->withQueryString();

        $rows = array_values(array_map(fn (Surah $s): array => [
            'id' => $s->id,
            'number' => $s->number,
            'name_latin' => $s->name_latin,
            'name_arabic' => $s->name_arabic,
            'ayah_count' => $s->ayah_count,
            'juz_start' => $s->juz_start,
        ], $paginator->items()));

        return Inertia::render('admin/quran/surahs', [
            'surahs' => [
                'data' => $rows,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ],
            'filters' => [
                'juz' => $juz,
                'search' => $search,
            ],
        ]);
    }
}
