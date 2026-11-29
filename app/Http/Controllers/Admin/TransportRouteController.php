<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\TransportRoute;
use App\Models\TransportRouteStudent;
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
 * Fasilitas > Rute Antar-Jemput & Peserta Siswa.
 */
class TransportRouteController extends Controller
{
    public function __construct(private readonly TransportService $service) {}

    public function index(Request $request): Response
    {
        $unitId = $request->integer('unit_id') ?: null;
        $search = trim($request->string('search')->toString());

        $paginator = TransportRoute::query()
            ->with([
                'unit:id,code',
                'vehicle:id,code,name,capacity',
                'passengers.student:id,nis,name',
            ])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('pickup_area', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $rows = array_values(array_map(fn (TransportRoute $r): array => [
            'id' => $r->id,
            'unit_id' => $r->unit_id,
            'unit' => $r->unit->code,
            'vehicle_id' => $r->vehicle_id,
            'vehicle_label' => $r->vehicle ? "{$r->vehicle->code} — {$r->vehicle->name}" : null,
            'capacity' => $r->vehicle?->capacity,
            'name' => $r->name,
            'pickup_area' => $r->pickup_area,
            'departure_time' => $r->departure_time,
            'return_time' => $r->return_time,
            'monthly_fee' => $r->monthly_fee,
            'is_active' => $r->is_active,
            'passengers' => $r->passengers->map(fn (TransportRouteStudent $p): array => [
                'id' => $p->id,
                'student_name' => $p->student->name,
                'student_nis' => $p->student->nis,
                'pickup_point' => $p->pickup_point,
            ])->values()->all(),
        ], $paginator->items()));

        $units = array_values(Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->all());

        $vehicles = array_values(TransportVehicle::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (TransportVehicle $v): array => ['id' => $v->id, 'label' => "{$v->code} — {$v->name}"])
            ->all());

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $students = array_values(Student::query()
            ->with(['enrollments' => fn ($q) => $q->where('academic_year_id', $activeYearId)->with('classroom:id,name')])
            ->where('status', 'active')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderBy('name')
            ->limit(1000)
            ->get(['id', 'unit_id', 'nis', 'name'])
            ->map(fn (Student $s): array => [
                'id' => $s->id,
                'unit_id' => $s->unit_id,
                'label' => "{$s->name} ({$s->nis})",
                'classroom' => $s->enrollments->first()?->classroom->name,
            ])
            ->all());

        return Inertia::render('admin/facilities/routes', [
            'routes' => [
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
            'units' => $units,
            'vehicles' => $vehicles,
            'students' => $students,
            'filters' => [
                'unit_id' => $unitId,
                'search' => $search,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->createRoute($this->validatedRoute($request), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rute antar-jemput ditambahkan.']);

        return back();
    }

    public function update(Request $request, TransportRoute $route): RedirectResponse
    {
        $this->service->updateRoute($route, $this->validatedRoute($request), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rute antar-jemput diperbarui.']);

        return back();
    }

    public function destroy(Request $request, TransportRoute $route): RedirectResponse
    {
        $this->service->deleteRoute($route, $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rute antar-jemput dihapus.']);

        return back();
    }

    public function addPassenger(Request $request, TransportRoute $route): RedirectResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required_without:student_id', 'array', 'max:100'],
            'student_ids.*' => ['integer', 'distinct', 'exists:students,id'],
            'student_id' => ['required_without:student_ids', 'integer', 'exists:students,id'],
            'pickup_point' => ['nullable', 'string', 'max:160'],
        ], [], ['student_ids' => 'siswa', 'student_id' => 'siswa', 'pickup_point' => 'titik jemput']);

        $ids = isset($validated['student_ids'])
            ? array_map('intval', $validated['student_ids'])
            : [(int) $validated['student_id']];

        $added = $this->service->addPassengers(
            $route,
            array_values($ids),
            isset($validated['pickup_point']) ? (string) $validated['pickup_point'] : null,
            $this->actor($request),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $added > 0 ? "{$added} siswa didaftarkan ke rute antar-jemput." : 'Semua siswa terpilih sudah terdaftar di rute ini.']);

        return back();
    }

    public function removePassenger(Request $request, TransportRouteStudent $passenger): RedirectResponse
    {
        $this->service->removePassenger($passenger, $this->actor($request));
        Inertia::flash('toast', ['type' => 'info', 'message' => 'Siswa dikeluarkan dari rute antar-jemput.']);

        return back();
    }

    /**
     * @return array{
     *     unit_id: int,
     *     vehicle_id?: int|null,
     *     name: string,
     *     pickup_area: string,
     *     departure_time: string,
     *     return_time?: string|null,
     *     monthly_fee: int,
     *     is_active: bool,
     * }
     */
    private function validatedRoute(Request $request): array
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:transport_vehicles,id'],
            'name' => ['required', 'string', 'max:120'],
            'pickup_area' => ['required', 'string', 'max:160'],
            'departure_time' => ['required', 'date_format:H:i'],
            'return_time' => ['nullable', 'date_format:H:i'],
            'monthly_fee' => ['required', 'integer', 'min:0', 'max:10000000'],
            'is_active' => ['boolean'],
        ], [], [
            'unit_id' => 'unit',
            'vehicle_id' => 'kendaraan',
            'name' => 'nama rute',
            'pickup_area' => 'wilayah jemput',
            'departure_time' => 'jam berangkat',
            'return_time' => 'jam pulang',
            'monthly_fee' => 'biaya bulanan',
        ]);

        return [
            'unit_id' => (int) $validated['unit_id'],
            'vehicle_id' => isset($validated['vehicle_id']) ? (int) $validated['vehicle_id'] : null,
            'name' => (string) $validated['name'],
            'pickup_area' => (string) $validated['pickup_area'],
            'departure_time' => (string) $validated['departure_time'],
            'return_time' => isset($validated['return_time']) ? (string) $validated['return_time'] : null,
            'monthly_fee' => (int) $validated['monthly_fee'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
