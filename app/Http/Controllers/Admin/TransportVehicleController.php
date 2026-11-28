<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TransportVehicle;
use App\Models\Unit;
use App\Models\User;
use App\Services\Facilities\TransportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fasilitas > Kendaraan Antar-Jemput.
 */
class TransportVehicleController extends Controller
{
    public function __construct(private readonly TransportService $service) {}

    public function index(Request $request): Response
    {
        $unitId = $request->integer('unit') ?: null;
        $search = trim($request->string('search')->toString());

        $paginator = TransportVehicle::query()
            ->with('unit:id,code')
            ->withCount('routes')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('plate_number', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('driver_name', 'like', "%{$search}%");
                });
            })
            ->orderBy('code')
            ->paginate(25)
            ->withQueryString();

        $rows = array_values(array_map(fn (TransportVehicle $v): array => [
            'id' => $v->id,
            'unit_id' => $v->unit_id,
            'unit_name' => $v->unit->code,
            'code' => $v->code,
            'plate_number' => $v->plate_number,
            'name' => $v->name,
            'driver_name' => $v->driver_name,
            'driver_phone' => $v->driver_phone ?? '',
            'capacity' => $v->capacity,
            'routes_count' => $v->routes_count,
            'is_active' => $v->is_active ? '1' : '0',
            'status_label' => $v->is_active ? 'Aktif' : 'Nonaktif',
        ], $paginator->items()));

        $units = array_values(Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => "{$u->code} — {$u->name}"])
            ->all());

        return Inertia::render('admin/facilities/vehicles', [
            'vehicles' => [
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
            'filters' => ['search' => $search, 'unit' => $unitId],
            'unitOptions' => $units,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->createVehicle($this->validated($request), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kendaraan antar-jemput ditambahkan.']);

        return back();
    }

    public function update(Request $request, TransportVehicle $vehicle): RedirectResponse
    {
        $this->service->updateVehicle($vehicle, $this->validated($request), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data kendaraan diperbarui.']);

        return back();
    }

    public function destroy(Request $request, TransportVehicle $vehicle): RedirectResponse
    {
        $this->service->deleteVehicle($vehicle, $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kendaraan dihapus.']);

        return back();
    }

    /**
     * @return array{
     *     unit_id: int,
     *     code: string,
     *     plate_number: string,
     *     name: string,
     *     driver_name: string,
     *     driver_phone?: string|null,
     *     capacity: int,
     *     is_active: bool,
     * }
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'code' => ['required', 'string', 'max:30'],
            'plate_number' => ['required', 'string', 'max:25'],
            'name' => ['required', 'string', 'max:100'],
            'driver_name' => ['required', 'string', 'max:120'],
            'driver_phone' => ['nullable', 'string', 'max:30'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ], [], [
            'unit_id' => 'unit',
            'code' => 'kode kendaraan',
            'plate_number' => 'nomor polisi',
            'name' => 'nama kendaraan',
            'driver_name' => 'nama sopir',
            'driver_phone' => 'no. HP sopir',
            'capacity' => 'kapasitas',
            'is_active' => 'status',
        ]);

        return [
            'unit_id' => (int) $validated['unit_id'],
            'code' => (string) $validated['code'],
            'plate_number' => (string) $validated['plate_number'],
            'name' => (string) $validated['name'],
            'driver_name' => (string) $validated['driver_name'],
            'driver_phone' => isset($validated['driver_phone']) ? (string) $validated['driver_phone'] : null,
            'capacity' => (int) $validated['capacity'],
            'is_active' => (bool) $validated['is_active'],
        ];
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
