<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffAttendancePenalty;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\StaffAttendancePenaltyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Absensi > Denda & Potongan pegawai.
 */
class StaffAttendancePenaltyController extends Controller
{
    private const KINDS = [
        'late' => 'Terlambat',
        'absent' => 'Alpa / Tidak Hadir',
        'early_leave' => 'Pulang Cepat',
        'leave' => 'Izin Pribadi (per hari)',
        'sick' => 'Sakit (per hari)',
    ];

    public function __construct(private readonly StaffAttendancePenaltyService $service) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $unitId = $request->integer('unit') ?: null;
        $kind = trim($request->string('kind')->toString());

        $paginator = StaffAttendancePenalty::query()
            ->with('unit:id,code,name')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(array_key_exists($kind, self::KINDS), fn (Builder $q) => $q->where('kind', $kind))
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('unit_id')
            ->orderBy('kind')
            ->orderBy('min_minutes')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $rows = array_values(array_map(fn (StaffAttendancePenalty $p): array => [
            'id' => $p->id,
            'unit_id' => $p->unit_id,
            'unit_name' => $p->unit->code,
            'name' => $p->name,
            'kind' => $p->kind,
            'kind_label' => self::KINDS[$p->kind] ?? $p->kind,
            'min_minutes' => $p->min_minutes,
            'amount' => $p->amount,
            'is_active' => $p->is_active ? '1' : '0',
            'status_label' => $p->is_active ? 'Aktif' : 'Nonaktif',
            'notes' => $p->notes ?? '',
        ], $paginator->items()));

        $units = Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => "{$u->code} — {$u->name}"])
            ->values()
            ->all();

        return Inertia::render('admin/attendance/penalties', [
            'penalties' => [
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
                'kind' => $kind !== '' ? $kind : null,
            ],
            'unitOptions' => $units,
            'kindOptions' => array_map(
                static fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
                array_keys(self::KINDS),
                array_values(self::KINDS),
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $this->service->save(null, $this->validatePenalty($request), $actor);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aturan potongan ditambahkan.']);

        return back();
    }

    public function update(Request $request, StaffAttendancePenalty $penalty): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $this->service->save($penalty, $this->validatePenalty($request), $actor);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aturan potongan diperbarui.']);

        return back();
    }

    public function destroy(Request $request, StaffAttendancePenalty $penalty): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $this->service->delete($penalty, $actor);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aturan potongan dihapus.']);

        return back();
    }

    /**
     * @return array{unit_id: int, name: string, kind: string, min_minutes: int, amount: int, is_active: bool, notes: ?string}
     */
    private function validatePenalty(Request $request): array
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'min_minutes' => ['required', 'integer', 'min:0', 'max:600'],
            'amount' => ['required', 'integer', 'min:0', 'max:100000000'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], [
            'unit_id' => 'unit',
            'name' => 'nama aturan',
            'kind' => 'jenis pelanggaran',
            'min_minutes' => 'minimal menit',
            'amount' => 'nominal potongan',
            'is_active' => 'status aktif',
            'notes' => 'catatan',
        ]);

        return [
            'unit_id' => (int) $validated['unit_id'],
            'name' => trim((string) $validated['name']),
            'kind' => (string) $validated['kind'],
            'min_minutes' => (int) $validated['min_minutes'],
            'amount' => (int) $validated['amount'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                ? trim((string) $validated['notes'])
                : null,
        ];
    }
}
