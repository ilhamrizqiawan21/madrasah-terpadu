<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VerifyStaffAttendanceRequest;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\Attendance\StaffAttendanceService;
use App\Support\AppTimezone;
use App\Support\TableExport;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Absensi > Absensi Pegawai (rekap harian guru & staf + pengecekan gerbang, T-1601, T-2441).
 */
class StaffAttendanceController extends Controller
{
    public function __construct(
        private readonly StaffAttendanceService $service,
    ) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        Gate::authorize('viewAny', StaffAttendance::class);

        $actor = $this->actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);

        $tz = AppTimezone::name();
        $workDate = $request->string('work_date')->toString();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)) {
            $workDate = CarbonImmutable::now($tz)->toDateString();
        }
        $search = trim($request->string('search')->toString());
        $onlyUnverified = $request->boolean('unverified');

        $staffRoles = array_map(fn (Role $r): string => $r->value, Role::adminArea());

        $staffQuery = User::query()
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('name', $staffRoles))
            ->when($boundUnitId !== null, fn (Builder $q) => $q->whereHas('staffProfile', fn (Builder $p) => $p->where('unit_id', $boundUnitId)))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $sq) => $sq
                ->where('name', 'like', "%{$search}%")
                ->orWhere('username', 'like', "%{$search}%")))
            ->when($onlyUnverified, fn (Builder $q) => $q->whereHas('staffAttendances', fn (Builder $a) => $a
                ->whereDate('work_date', $workDate)
                ->whereNull('verified_at')))
            ->orderBy('name')
            ->orderBy('id');

        $statusLabels = ['present' => 'Hadir', 'late' => 'Terlambat', 'leave' => 'Izin', 'sick' => 'Sakit', 'absent' => 'Alpa'];
        $export = TableExport::respond(
            $request,
            'Absensi Pegawai Harian',
            CarbonImmutable::parse($workDate)->translatedFormat('l, j F Y'),
            ['No', 'Nama', 'Username', 'Status', 'Masuk', 'Pulang', 'Sumber', 'Pemeriksaan', 'Catatan'],
            function () use ($staffQuery, $workDate, $tz, $statusLabels): array {
                $staff = (clone $staffQuery)->get();
                $recs = StaffAttendance::query()
                    ->whereDate('work_date', $workDate)
                    ->whereIn('user_id', $staff->modelKeys())
                    ->get()
                    ->keyBy('user_id');

                return TableExport::numbered($staff->map(function (User $u) use ($recs, $tz, $statusLabels): array {
                    /** @var StaffAttendance|null $r */
                    $r = $recs->get($u->id);

                    return [
                        $u->name,
                        $u->username,
                        $r !== null ? ($statusLabels[$r->status] ?? $r->status) : 'Belum tercatat',
                        $r?->check_in_at?->setTimezone($tz)->format('H.i'),
                        $r?->check_out_at?->setTimezone($tz)->format('H.i'),
                        $r !== null ? ($r->source === 'gate' ? 'Gerbang' : 'Manual') : null,
                        $r !== null ? ($r->isVerified() ? 'Sudah dicek' : 'Belum dicek') : null,
                        $r?->note,
                    ];
                }));
            },
        );
        if ($export !== null) {
            return $export;
        }

        $unverifiedCount = StaffAttendance::query()
            ->whereDate('work_date', $workDate)
            ->whereNull('verified_at')
            ->whereHas('user', function (Builder $q) use ($staffRoles, $boundUnitId): void {
                $q->whereHas('roles', fn (Builder $r) => $r->whereIn('name', $staffRoles))
                    ->when($boundUnitId !== null, fn (Builder $u) => $u->whereHas('staffProfile', fn (Builder $p) => $p->where('unit_id', $boundUnitId)));
            })
            ->count();

        $paginator = (clone $staffQuery)
            ->paginate(25)
            ->withQueryString();

        $userIds = collect($paginator->items())->pluck('id')->all();
        $records = StaffAttendance::query()
            ->with('verifier:id,name')
            ->whereDate('work_date', $workDate)
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy('user_id');

        $rows = array_values(array_map(function (User $staff) use ($records, $tz): array {
            /** @var StaffAttendance|null $record */
            $record = $records->get($staff->id);

            return [
                'user_id' => $staff->id,
                'name' => $staff->name,
                'username' => $staff->username,
                'attendance' => $record !== null ? [
                    'id' => $record->id,
                    'status' => $record->status,
                    'source' => $record->source,
                    'source_label' => $record->source === 'gate' ? 'Gerbang' : 'Manual',
                    'is_verified' => $record->isVerified(),
                    'verified_at' => $record->verified_at?->setTimezone($tz)->format('d/m/Y H:i'),
                    'verified_by_name' => $record->verifier?->name,
                    'check_in_time' => $record->check_in_at?->setTimezone($tz)->format('H:i'),
                    'check_out_time' => $record->check_out_at?->setTimezone($tz)->format('H:i'),
                    'note' => $record->note,
                ] : null,
            ];
        }, $paginator->items()));

        return Inertia::render('admin/attendance/staff', [
            'rows' => [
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
            'unverifiedCount' => $unverifiedCount,
            'filters' => [
                'work_date' => $workDate,
                'search' => $search,
                'unverified' => $onlyUnverified,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage', StaffAttendance::class);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'work_date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', 'in:present,late,leave,sick,absent'],
            'check_in_time' => ['nullable', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], [
            'user_id' => 'pegawai',
            'work_date' => 'tanggal',
            'status' => 'status kehadiran',
            'check_in_time' => 'jam masuk',
            'check_out_time' => 'jam pulang',
            'note' => 'catatan',
        ]);

        $actor = $this->actor($request);

        $staff = User::query()->with('staffProfile')->findOrFail((int) $validated['user_id']);
        abort_unless(
            UnitScope::allows($actor, $staff->staffProfile?->unit_id),
            403,
            'Anda hanya dapat mengelola presensi pegawai unit Anda sendiri.',
        );

        $this->service->recordManual($actor, $staff, [
            'work_date' => (string) $validated['work_date'],
            'status' => (string) $validated['status'],
            'check_in_time' => $validated['check_in_time'] ?? null,
            'check_out_time' => $validated['check_out_time'] ?? null,
            'note' => $validated['note'] ?? null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Presensi pegawai disimpan.',
        ]);

        return back()->with('success', 'Presensi pegawai disimpan.');
    }

    public function verify(VerifyStaffAttendanceRequest $request): RedirectResponse
    {
        Gate::authorize('manage', StaffAttendance::class);

        $actor = $this->actor($request);
        $ids = $request->attendanceIds();

        // Akun pegawai yang sudah dihapus (soft delete) tetap dimuat agar cakupan unitnya bisa dicek.
        $records = StaffAttendance::query()
            ->with(['user' => fn (BelongsTo $q) => $q->withTrashed()->with('staffProfile')])
            ->whereIn('id', $ids)
            ->get();

        foreach ($records as $record) {
            abort_unless(
                UnitScope::allows($actor, $record->user->staffProfile?->unit_id),
                403,
                'Anda hanya dapat mengecek presensi pegawai unit Anda sendiri.',
            );
        }

        $verifiedCount = $this->service->verify($ids, $actor);

        $message = $verifiedCount > 0
            ? "{$verifiedCount} catatan presensi ditandai sudah dicek."
            : 'Catatan presensi yang dipilih sudah dicek sebelumnya.';

        Inertia::flash('toast', [
            'type' => $verifiedCount > 0 ? 'success' : 'info',
            'message' => $message,
        ]);

        return back()->with('success', $message);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
