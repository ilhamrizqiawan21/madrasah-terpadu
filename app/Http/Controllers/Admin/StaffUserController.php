<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\EmploymentStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StaffAssignmentType;
use App\Exceptions\StaffUserGuardException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StaffUserRequest;
use App\Http\Requests\Admin\UpdateStaffUserStatusRequest;
use App\Http\Resources\StaffUserResource;
use App\Models\AcademicYear;
use App\Models\AllowanceType;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\AllowanceService;
use App\Services\Users\StaffUserService;
use App\Support\TableExport;
use App\Support\UnitScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffUserController extends Controller
{
    private const SORTABLE = ['name', 'username', 'last_login_at', 'base_salary'];

    public function __construct(private readonly StaffUserService $service, private readonly AllowanceService $allowances) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        Gate::authorize('viewAny', User::class);

        $actor = $request->user();
        $canManage = $actor instanceof User && $actor->can('create', User::class);
        $canPayroll = $actor instanceof User && $actor->can(Permission::PayrollManage->value);
        $search = trim((string) $request->query('search', ''));
        $role = (string) $request->query('role', '');
        $status = (string) $request->query('status', '');
        $boundUnitId = $actor instanceof User ? UnitScope::boundUnitId($actor) : null;
        $unitId = $boundUnitId ?? ($request->integer('unit') ?: null);
        $assignment = StaffAssignmentType::tryFrom((string) $request->query('assignment', ''));
        $sort = in_array($request->query('sort'), self::SORTABLE, true) ? (string) $request->query('sort') : 'name';
        if (! $canManage && $sort === 'base_salary') {
            $sort = 'name';
        }
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $usersQuery = StaffUserService::staffQuery()
            ->with([
                'roles',
                'staffProfile.unit',
                'staffProfile.allowances',
                'homeroomClassrooms' => fn ($query) => $query
                    ->with('unit')
                    ->when($activeYearId !== null, fn ($q) => $q->where('academic_year_id', $activeYearId))
                    ->where('is_active', true)
                    ->orderBy('name'),
            ])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $inner) use ($search, $canManage): void {
                $inner->whereLike('name', "%{$search}%")
                    ->orWhereLike('username', "%{$search}%")
                    ->orWhereLike('phone', "%{$search}%")
                    ->orWhereHas('staffProfile', function (Builder $p) use ($search, $canManage): void {
                        $p->whereLike('nip', "%{$search}%");
                        if ($canManage) {
                            $p->orWhereLike('nuptk', "%{$search}%")
                                ->orWhereLike('nik', "%{$search}%");
                        }
                    });
            }))
            ->when(in_array($role, StaffUserService::staffRoleValues(), true), fn (Builder $query) => $query->role($role))
            ->when($unitId !== null, fn (Builder $query) => $query->whereHas('staffProfile', fn (Builder $p) => $p->where('unit_id', $unitId)))
            ->when($assignment !== null, fn (Builder $query) => $query->whereHas('staffProfile', fn (Builder $p) => $p->where('assignment_type', $assignment?->value)))
            ->when($status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when(
                $sort === 'base_salary',
                fn (Builder $query) => $query->orderBy(
                    StaffProfile::query()->select('base_salary')->whereColumn('staff_profiles.user_id', 'users.id')->limit(1),
                    $direction,
                ),
                fn (Builder $query) => $query->orderBy($sort, $direction),
            )
            ->orderBy('id');

        $export = TableExport::respond(
            $request,
            'Daftar Guru & Staf',
            'Per '.now('Asia/Makassar')->translatedFormat('j F Y'),
            ['No', 'Nama', 'NIP', 'Unit', 'Jabatan', 'Peran', 'Status kepegawaian', 'Wali kelas', 'Akun'],
            fn (): array => TableExport::numbered((clone $usersQuery)->get()->map(fn (User $u): array => [
                $u->name, $u->staffProfile?->nip, $u->staffProfile?->unit?->code, $u->staffProfile?->position,
                $u->roles->pluck('name')->map(fn (string $name): string => Role::tryFrom($name)?->label() ?? $name)->implode(', '),
                $u->staffProfile?->employment_status?->label(),
                $u->homeroomClassrooms->pluck('name')->implode(', '),
                $u->is_active ? 'Aktif' : 'Nonaktif',
            ])),
        );
        if ($export !== null) {
            return $export;
        }

        $users = (clone $usersQuery)
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/users/index', [
            'users' => StaffUserResource::collection($users),
            'canManage' => $canManage,
            'allowanceTypes' => $canPayroll ? AllowanceType::query()->where('is_active', true)->where('source', AllowanceType::MANUAL)
                ->orderBy('name')->get(['id', 'name', 'default_amount', 'unit_id'])->all() : [],
            'filters' => [
                'search' => $search,
                'role' => $role,
                'status' => $status,
                'sort' => $sort,
                'direction' => $direction,
                'unit' => $unitId,
                'assignment' => $request->string('assignment')->toString(),
            ],
            'assignmentOptions' => array_map(
                fn (StaffAssignmentType $t): array => ['value' => $t->value, 'label' => $t->label()],
                StaffAssignmentType::cases(),
            ),
            'employmentOptions' => array_map(
                fn (EmploymentStatus $e): array => ['value' => $e->value, 'label' => $e->label()],
                EmploymentStatus::cases(),
            ),
            'roleOptions' => array_map(
                fn (Role $option): array => ['value' => $option->value, 'label' => $option->label()],
                Role::staff(),
            ),
            'unitOptions' => Unit::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->get(['id', 'code', 'name'])
                ->map(fn (Unit $unit): array => [
                    'id' => $unit->id,
                    'code' => $unit->code,
                    'name' => $unit->name,
                ])
                ->values(),
        ]);
    }

    public function store(StaffUserRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $result = $this->service->create(
            $request->staffData(),
            $this->actor($request),
            $request->profileData(),
            $request->chosenPassword(),
            $request->file('photo'),
        );
        $this->syncAllowances($request, $result['user']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data pegawai berhasil ditambahkan.']);

        // Kata sandi acak ditampilkan sekali; kata sandi yang diketik admin tidak perlu ditampilkan ulang.
        if ($request->chosenPassword() === null) {
            Inertia::flash('credentials', [
                'name' => $result['user']->name,
                'username' => $result['user']->username,
                'password' => $result['password'],
            ]);
        }

        return back();
    }

    public function update(StaffUserRequest $request, User $staffUser): RedirectResponse
    {
        Gate::authorize('update', $staffUser);

        try {
            $this->service->update(
                $staffUser,
                $request->staffData(),
                $this->actor($request),
                $request->profileData(),
                $request->chosenPassword(),
                $request->file('photo'),
            );
        } catch (StaffUserGuardException $exception) {
            return $this->rejected($exception);
        }
        $this->syncAllowances($request, $staffUser);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun staf berhasil diperbarui.']);

        return back();
    }

    /** Ceklis jabatan hanya diproses untuk pengguna berhak penggajian (bendahara dan admin). */
    private function syncAllowances(StaffUserRequest $request, User $user): void
    {
        $ids = $request->allowanceTypeIds();
        $actor = $request->user();
        $profile = $user->fresh('staffProfile')?->staffProfile;
        if ($ids === null || $profile === null || ! $actor instanceof User || ! $actor->can(Permission::PayrollManage->value)) {
            return;
        }
        $this->allowances->syncChecklist($profile, $ids, $actor);
    }

    public function updateStatus(UpdateStaffUserStatusRequest $request, User $staffUser): RedirectResponse
    {
        Gate::authorize('updateStatus', $staffUser);

        $active = $request->boolean('is_active');

        try {
            $this->service->setActive($staffUser, $active, $this->actor($request));
        } catch (StaffUserGuardException $exception) {
            return $this->rejected($exception);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $active ? 'Akun staf diaktifkan kembali.' : 'Akun staf dinonaktifkan.',
        ]);

        return back();
    }

    public function resetPassword(Request $request, User $staffUser): RedirectResponse
    {
        Gate::authorize('resetPassword', $staffUser);

        $password = $this->service->resetPassword($staffUser, $this->actor($request));

        Inertia::flash([
            'toast' => ['type' => 'success', 'message' => 'Kata sandi berhasil direset.'],
            'credentials' => [
                'name' => $staffUser->name,
                'username' => $staffUser->username,
                'password' => $password,
            ],
        ]);

        return back();
    }

    public function destroy(Request $request, User $staffUser): RedirectResponse
    {
        Gate::authorize('delete', $staffUser);

        try {
            $this->service->delete($staffUser, $this->actor($request));
        } catch (StaffUserGuardException $exception) {
            return $this->rejected($exception);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data pegawai dihapus.']);

        return back();
    }

    /**
     * Hapus terpilih (aplikasi lama): akun yang tidak boleh dihapus dilewati dan dilaporkan.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $actor = $this->actor($request);
        $users = StaffUserService::staffQuery()->with(['roles', 'staffProfile'])->whereIn('id', $validated['ids'])->orderBy('id')->get();
        $deleted = 0;
        $skipped = 0;

        foreach ($users as $user) {
            if (Gate::denies('delete', $user)) {
                $skipped++;

                continue;
            }

            try {
                $this->service->delete($user, $actor);
                $deleted++;
            } catch (StaffUserGuardException) {
                $skipped++;
            }
        }

        Inertia::flash('toast', [
            'type' => $skipped === 0 ? 'success' : 'error',
            'message' => $skipped === 0 ? "{$deleted} data pegawai dihapus." : "{$deleted} dihapus, {$skipped} dilewati (akun sendiri atau admin aktif terakhir).",
        ]);

        return back();
    }

    public function photo(User $staffUser): StreamedResponse
    {
        Gate::authorize('view', $staffUser);

        $path = $staffUser->staffProfile?->photo_path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function rejected(StaffUserGuardException $exception): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

        return back();
    }
}
