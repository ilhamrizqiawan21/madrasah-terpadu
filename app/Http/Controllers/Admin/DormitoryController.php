<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Models\DormitoryPlacement;
use App\Models\DormitoryRoom;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dormitory\DormitoryService;
use App\Support\AppTimezone;
use App\Support\Paginated;
use App\Support\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kamar asrama dan penempatan siswa (T-1606).
 */
class DormitoryController extends Controller
{
    public function __construct(private readonly DormitoryService $service) {}

    public function index(Request $request): Response
    {
        $contextUnitCode = SchoolContext::resolve($request->session())['unit'];
        $unitId = $request->filled('unit_id')
            ? $request->integer('unit_id')
            : ($contextUnitCode !== null ? Unit::query()->where('code', $contextUnitCode)->value('id') : null);
        $unitId = is_int($unitId) ? $unitId : null;
        $gender = $request->string('gender')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $rooms = DormitoryRoom::query()
            ->with([
                'unit:id,code,name',
                'activePlacements' => fn ($q) => $q->with('student:id,nis,name,gender')->orderBy('placed_on'),
            ])
            ->withCount('activePlacements')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when(in_array($gender, [Gender::Male->value, Gender::Female->value], true), fn (Builder $q) => $q->where('gender', $gender))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('building', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (DormitoryRoom $room): array => [
                'id' => $room->id,
                'unit_id' => $room->unit_id,
                'unit' => $room->unit->code,
                'name' => $room->name,
                'building' => $room->building,
                'gender' => $room->gender->value,
                'gender_label' => $room->gender->label(),
                'capacity' => $room->capacity,
                'occupied' => (int) ($room->active_placements_count ?? 0),
                'is_active' => $room->is_active,
                'occupants' => $room->activePlacements->map(fn (DormitoryPlacement $p): array => [
                    'id' => $p->id,
                    'student_id' => $p->student_id,
                    'nis' => $p->student->nis,
                    'name' => $p->student->name,
                    'placed_on' => $p->placed_on->toDateString(),
                    'notes' => $p->notes,
                ])->values()->all(),
            ]);

        $placedStudentIds = DormitoryPlacement::query()
            ->whereNull('left_on')
            ->pluck('student_id');

        $availableStudents = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->whereNotIn('id', $placedStudentIds)
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderBy('name')
            ->limit(250)
            ->get(['id', 'nis', 'name', 'gender'])
            ->map(fn (Student $s): array => [
                'id' => $s->id,
                'nis' => $s->nis,
                'name' => $s->name,
                'gender' => $s->gender->value,
            ])
            ->values()
            ->all();

        $units = Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->values()
            ->all();

        return Inertia::render('admin/dormitory/index', [
            'rooms' => Paginated::props($rooms),
            'units' => $units,
            'availableStudents' => $availableStudents,
            'today' => now(AppTimezone::name())->toDateString(),
            'filters' => [
                'unit_id' => $unitId,
                'gender' => $gender,
                'search' => $search,
            ],
        ]);
    }

    public function storeRoom(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = $this->validateRoom($request);
        $this->service->saveRoom(null, $data, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kamar asrama ditambahkan.']);

        return back();
    }

    public function updateRoom(Request $request, DormitoryRoom $room): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = $this->validateRoom($request);
        $this->service->saveRoom($room, $data, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kamar asrama diperbarui.']);

        return back();
    }

    public function destroyRoom(Request $request, DormitoryRoom $room): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $this->service->deleteRoom($room, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kamar asrama dihapus.']);

        return back();
    }

    public function placeStudent(Request $request, DormitoryRoom $room): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'placed_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], [
            'student_id' => 'siswa',
            'placed_on' => 'tanggal masuk',
            'notes' => 'catatan',
        ]);

        $student = Student::query()->findOrFail((int) $data['student_id']);
        $this->service->placeStudent(
            $room,
            $student,
            (string) $data['placed_on'],
            isset($data['notes']) ? (string) $data['notes'] : null,
            $actor,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Siswa ditempatkan di kamar asrama.']);

        return back();
    }

    public function endPlacement(Request $request, DormitoryPlacement $placement): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = $request->validate([
            'left_on' => ['required', 'date'],
        ], [], [
            'left_on' => 'tanggal keluar',
        ]);

        $this->service->removePlacement($placement, (string) $data['left_on'], $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Siswa dikeluarkan dari kamar asrama.']);

        return back();
    }

    /**
     * @return array{unit_id: int, name: string, building: ?string, gender: string, capacity: int, is_active: bool}
     */
    private function validateRoom(Request $request): array
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'name' => ['required', 'string', 'max:80'],
            'building' => ['nullable', 'string', 'max:80'],
            'gender' => ['required', Rule::in([Gender::Male->value, Gender::Female->value])],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], [
            'unit_id' => 'unit',
            'name' => 'nama kamar',
            'building' => 'gedung',
            'gender' => 'jenis kelamin',
            'capacity' => 'kapasitas',
            'is_active' => 'status aktif',
        ]);

        return [
            'unit_id' => (int) $validated['unit_id'],
            'name' => trim((string) $validated['name']),
            'building' => isset($validated['building']) && trim((string) $validated['building']) !== ''
                ? trim((string) $validated['building'])
                : null,
            'gender' => (string) $validated['gender'],
            'capacity' => (int) $validated['capacity'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];
    }
}
