<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Billing\SiblingFamilyService;
use App\Support\TableExport;
use App\Support\UnitScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Daftar keluarga siswa bersaudara dan detail urutan anak (ADR-066 / T-2428).
 */
class SiblingFamilyController extends Controller
{
    public function __construct(
        private readonly SiblingFamilyService $service,
    ) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can(Permission::SiblingsView->value), 403);

        $search = trim((string) $request->string('search'));
        $unitId = $request->filled('unit_id') ? $request->integer('unit_id') : null;
        $childrenCount = $request->string('children_count')->toString();
        $status = $request->string('status')->toString();
        $page = max(1, $request->integer('page', 1));

        $filters = [
            'search' => $search,
            'unit_id' => $unitId,
            'children_count' => $childrenCount,
            'status' => $status,
            'page' => $page,
        ];

        $export = TableExport::respond(
            $request,
            'Daftar Siswa Bersaudara',
            'Keluarga dengan dua anak aktif atau lebih · Dicetak '.now('Asia/Makassar')->format('d/m/Y'),
            ['No', 'Wali utama', 'Hubungan', 'No. HP', 'Jumlah anak', 'Anak-anak (urutan)', 'Status diskon'],
            fn (): array => TableExport::numbered(array_map(
                static fn (array $family): array => [
                    $family['primary_guardian_name'],
                    $family['primary_guardian_relation_label'],
                    $family['primary_guardian_phone'],
                    $family['children_count'],
                    implode('; ', array_map(
                        static fn (array $c): string => ($c['rank'] !== null ? "#{$c['rank']}" : '?')
                            ." {$c['name']} ({$c['unit_code']}"
                            .($c['classroom_name'] !== null ? " {$c['classroom_name']}" : '')
                            .')',
                        $family['children'],
                    )),
                    $family['discount_status_label'],
                ],
                $this->service->exportRows($actor, $filters),
            )),
        );
        if ($export !== null) {
            return $export;
        }

        $result = $this->service->list($actor, $filters);

        return Inertia::render('admin/billing/siblings/index', [
            'summary' => $result['summary'],
            'families' => $result['families'],
            'units' => UnitScope::unitOptions($actor, true),
            'filters' => [
                'search' => $search,
                'unit_id' => $unitId !== null ? (string) $unitId : '',
                'children_count' => $childrenCount,
                'status' => $status,
            ],
            'canViewStudents' => $actor->can(Permission::StudentsView->value),
        ]);
    }

    public function show(Request $request, int $guardian): Response
    {
        $actor = $this->actor($request);
        abort_unless($actor->can(Permission::SiblingsView->value), 403);

        $family = $this->service->findByGuardian($actor, $guardian);
        abort_if($family === null, 404);

        return Inertia::render('admin/billing/siblings/show', [
            'family' => $family,
            'canViewStudents' => $actor->can(Permission::StudentsView->value),
            'canViewGuardians' => $actor->canAny([Permission::GuardiansManage->value, Permission::UsersView->value]),
            'canViewDiscounts' => $actor->can(Permission::FeeTypesManage->value),
            'canViewInvoices' => $actor->can(Permission::InvoicesView->value),
        ]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
