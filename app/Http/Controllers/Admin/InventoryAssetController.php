<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryAsset;
use App\Models\Unit;
use App\Models\User;
use App\Services\Facilities\InventoryAssetService;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Fasilitas > Inventaris Aset & Sarana.
 */
class InventoryAssetController extends Controller
{
    private const CONDITIONS = [
        'good' => 'Baik',
        'fair' => 'Cukup / Perlu Perawatan',
        'damaged' => 'Rusak',
    ];

    public function __construct(private readonly InventoryAssetService $service) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        $unitId = $request->integer('unit') ?: null;
        $condition = trim($request->string('condition')->toString());
        $search = trim($request->string('search')->toString());

        $paginatorQuery = InventoryAsset::query()
            ->with('unit:id,code,name')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(array_key_exists($condition, self::CONDITIONS), fn (Builder $q) => $q->where('condition', $condition))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%");
                });
            })
            ->orderBy('unit_id')
            ->orderBy('code');

        $export = TableExport::respond(
            $request,
            'Daftar Inventaris',
            array_key_exists($condition, self::CONDITIONS) ? 'Kondisi: '.self::CONDITIONS[$condition] : 'Semua kondisi',
            ['No', 'Unit', 'Kode', 'Nama barang', 'Kategori', 'Lokasi', 'Jumlah', 'Kondisi', 'Tgl. perolehan', 'Keterangan'],
            fn (): array => TableExport::numbered((clone $paginatorQuery)->get()->map(fn (InventoryAsset $a): array => [
                $a->unit->code, $a->code, $a->name, $a->category, $a->location, $a->quantity, self::CONDITIONS[$a->condition] ?? $a->condition, $a->acquired_on?->format('d/m/Y'), $a->notes,
            ])),
        );
        if ($export !== null) {
            return $export;
        }

        $paginator = (clone $paginatorQuery)
            ->paginate(25)
            ->withQueryString();

        $rows = array_values(array_map(fn (InventoryAsset $a): array => [
            'id' => $a->id,
            'unit_id' => $a->unit_id,
            'unit_name' => $a->unit->code,
            'code' => $a->code,
            'name' => $a->name,
            'category' => $a->category,
            'location' => $a->location ?? '',
            'quantity' => $a->quantity,
            'condition' => $a->condition,
            'condition_label' => self::CONDITIONS[$a->condition] ?? $a->condition,
            'acquired_on' => $a->acquired_on?->toDateString() ?? '',
            'notes' => $a->notes ?? '',
        ], $paginator->items()));

        $units = array_values(Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => "{$u->code} — {$u->name}"])
            ->all());

        return Inertia::render('admin/facilities/inventory', [
            'assets' => [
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
                'search' => $search,
                'unit' => $unitId,
                'condition' => $condition !== '' ? $condition : null,
            ],
            'unitOptions' => $units,
            'conditionOptions' => array_map(
                fn (string $v, string $l): array => ['value' => $v, 'label' => $l],
                array_keys(self::CONDITIONS),
                array_values(self::CONDITIONS),
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->create($this->validated($request), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aset inventaris ditambahkan.']);

        return back();
    }

    public function update(Request $request, InventoryAsset $asset): RedirectResponse
    {
        $this->service->update($asset, $this->validated($request), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aset inventaris diperbarui.']);

        return back();
    }

    public function destroy(Request $request, InventoryAsset $asset): RedirectResponse
    {
        $this->service->delete($asset, $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aset inventaris dihapus.']);

        return back();
    }

    /**
     * @return array{
     *     unit_id: int,
     *     code: string,
     *     name: string,
     *     category: string,
     *     location?: string|null,
     *     quantity: int,
     *     condition: string,
     *     acquired_on?: string|null,
     *     notes?: string|null,
     * }
     */
    private function validated(Request $request): array
    {
        /** @var array{unit_id: int, code: string, name: string, category: string, location?: string|null, quantity: int, condition: string, acquired_on?: string|null, notes?: string|null} */
        return $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:120'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'condition' => ['required', Rule::in(array_keys(self::CONDITIONS))],
            'acquired_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], [
            'unit_id' => 'unit',
            'code' => 'kode aset',
            'name' => 'nama aset',
            'category' => 'kategori',
            'location' => 'lokasi',
            'quantity' => 'jumlah',
            'condition' => 'kondisi',
            'acquired_on' => 'tanggal perolehan',
            'notes' => 'catatan',
        ]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
