<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PrintStaffCardsRequest;
use App\Http\Requests\Admin\RegisterRfidCardRequest;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\StaffCardPdfService;
use App\Services\Attendance\StaffCardService;
use App\Services\Users\StaffUserService;
use App\Support\AppTimezone;
use App\Support\AppUrl;
use App\Support\UnitScope;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Absensi > Pegawai > Kartu Pegawai (T-2439, ADR-071 butir 3-4).
 */
class StaffCardController extends Controller
{
    public function __construct(
        private readonly StaffCardService $service,
        private readonly StaffCardPdfService $pdfService,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);
        $unitId = $boundUnitId ?? ($request->integer('unit_id') ?: null);
        $cardStatus = $request->string('card_status')->toString();
        $search = trim($request->string('search')->toString());

        $paginator = $this->filteredStaffQuery($unitId, $cardStatus, $search)
            ->paginate(25)
            ->withQueryString();

        $tz = AppTimezone::name();

        $rows = array_values(array_map(function (User $staff) use ($tz): array {
            $profile = $staff->staffProfile;
            $baseName = trim(implode(' ', array_filter([$profile?->title_prefix, $staff->name])));
            $fullName = $profile?->title_suffix ? "{$baseName}, {$profile->title_suffix}" : $baseName;
            $activeCard = $staff->activeStaffCard;
            $latestCard = $staff->staffCards->first();
            $revokedAt = $activeCard === null && $latestCard?->revoked_at !== null
                ? $latestCard->revoked_at->setTimezone($tz)->format('d/m/Y')
                : null;
            $rfidStatus = match (true) {
                $activeCard !== null => 'active',
                $revokedAt !== null => 'revoked',
                default => 'none',
            };

            return [
                'id' => $staff->id,
                'name' => $fullName,
                'nip' => $profile?->nip,
                'position' => $profile?->position,
                'unit_id' => $profile?->unit_id,
                'unit' => $profile?->unit?->code,
                'unit_name' => $profile?->unit?->name,
                'is_active' => $staff->is_active,
                'photo_url' => $profile?->photo_path !== null ? AppUrl::routePath('admin.users.photo', $staff->id) : null,
                'rfid_issued_at' => $activeCard?->issued_at->setTimezone($tz)->format('d/m/Y'),
                'rfid_revoked_at' => $revokedAt,
                'rfid_status' => $rfidStatus,
            ];
        }, $paginator->items()));

        $units = Unit::query()
            ->where('is_active', true)
            ->when($boundUnitId !== null, fn (Builder $q) => $q->where('id', $boundUnitId))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->all();

        return Inertia::render('admin/attendance/staff-cards', [
            'staff' => [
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
            'unitLocked' => $boundUnitId !== null,
            'filters' => [
                'unit_id' => $unitId,
                'card_status' => $cardStatus,
                'search' => $search,
            ],
            'csrfToken' => csrf_token(),
        ]);
    }

    public function registerRfid(RegisterRfidCardRequest $request, User $staffUser): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->authorizeStaffUnit($actor, $staffUser);

        try {
            $this->service->register($staffUser, $request->string('uid')->toString(), $actor);
        } catch (DomainException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);

            return back()->withErrors(['uid' => $exception->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Kartu RFID {$staffUser->name} berhasil didaftarkan.",
        ]);

        return back();
    }

    public function revoke(Request $request, User $staffUser): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->authorizeStaffUnit($actor, $staffUser);

        $revokedCount = $this->service->revoke($staffUser, $actor);

        Inertia::flash('toast', [
            'type' => $revokedCount > 0 ? 'success' : 'info',
            'message' => $revokedCount > 0
                ? "Kartu RFID {$staffUser->name} dicabut."
                : "{$staffUser->name} tidak memiliki kartu RFID aktif.",
        ]);

        return back();
    }

    public function destroyRfid(Request $request, User $staffUser): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->authorizeStaffUnit($actor, $staffUser);

        $deletedCount = $this->service->delete($staffUser, $actor);

        Inertia::flash('toast', [
            'type' => $deletedCount > 0 ? 'success' : 'info',
            'message' => $deletedCount > 0
                ? "Kartu RFID {$staffUser->name} dihapus permanen."
                : "{$staffUser->name} tidak memiliki data kartu RFID.",
        ]);

        return back();
    }

    public function printSingle(Request $request, User $staffUser): HttpResponse
    {
        $actor = $this->actor($request);
        $this->authorizeStaffUnit($actor, $staffUser);

        $pdf = $this->pdfService->renderForStaff($staffUser);
        $slug = Str::slug($staffUser->staffProfile?->nip ?: $staffUser->name) ?: (string) $staffUser->id;

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"kartu-pegawai-{$slug}.pdf\"",
        ]);
    }

    public function printBulk(PrintStaffCardsRequest $request): HttpResponse
    {
        $actor = $this->actor($request);
        $boundUnitId = UnitScope::boundUnitId($actor);
        $validated = $request->validated();

        /** @var list<int> $selectedIds */
        $selectedIds = array_values(array_map('intval', $validated['user_ids'] ?? []));

        if ($selectedIds !== []) {
            $staffList = StaffUserService::staffQuery()
                ->with(['staffProfile.unit'])
                ->whereIn('id', $selectedIds)
                ->orderBy('name')
                ->orderBy('id')
                ->get();

            foreach ($staffList as $staff) {
                $this->authorizeStaffUnit($actor, $staff);
            }
        } else {
            $unitId = $boundUnitId ?? (isset($validated['unit_id']) ? (int) $validated['unit_id'] : null);
            $cardStatus = (string) ($validated['card_status'] ?? '');
            $search = trim((string) ($validated['search'] ?? ''));

            $staffList = $this->filteredStaffQuery($unitId, $cardStatus, $search)->get();
        }

        $pdf = $this->pdfService->renderForStaffCollection($staffList);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="kartu-pegawai-massal.pdf"',
        ]);
    }

    /**
     * @return Builder<User>
     */
    private function filteredStaffQuery(?int $unitId, string $cardStatus, string $search): Builder
    {
        return StaffUserService::staffQuery()
            ->with([
                'staffProfile.unit:id,code,name',
                'activeStaffCard:id,user_id,issued_at',
                'staffCards' => fn ($q) => $q
                    ->orderByDesc('id')
                    ->select(['id', 'user_id', 'issued_at', 'revoked_at']),
            ])
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('staffProfile', fn (Builder $p) => $p->where('unit_id', $unitId)))
            ->when(
                in_array($cardStatus, ['active', 'rfid'], true),
                fn (Builder $q) => $q->whereHas('activeStaffCard'),
            )
            ->when(
                $cardStatus === 'revoked',
                fn (Builder $q) => $q
                    ->whereDoesntHave('activeStaffCard')
                    ->whereHas('staffCards', fn (Builder $c) => $c->whereNotNull('revoked_at')),
            )
            ->when(
                $cardStatus === 'none',
                fn (Builder $q) => $q->whereDoesntHave('staffCards'),
            )
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->whereLike('name', "%{$search}%")
                        ->orWhereHas('staffProfile', fn (Builder $p) => $p->whereLike('nip', "%{$search}%"));
                });
            })
            ->orderBy('name')
            ->orderBy('id');
    }

    private function authorizeStaffUnit(User $actor, User $staffUser): void
    {
        $staffUser->loadMissing('staffProfile');

        abort_unless(UnitScope::allows($actor, $staffUser->staffProfile?->unit_id), 403);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
