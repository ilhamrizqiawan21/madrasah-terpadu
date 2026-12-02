<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\BehaviorMonthlyRecapService;
use App\Services\Reports\ReportExportService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Rekap bulanan adab siswa untuk staf (ADR-048, T-1903).
 * Akses: Admin (semua unit), Kepala Unit (unitnya), BK (sesuai cakupan unit), Wali Kelas (rombel perwaliannya).
 * Cakupan memakai nama peran, bukan middleware izin: wali kelas adalah relasi rombel (`homeroom_teacher_id`), bukan peran atau izin.
 * Rekap membaca rombel tahun ajaran aktif saja.
 */
class BehaviorMonthlyRecapController extends Controller
{
    public function __construct(
        private readonly BehaviorMonthlyRecapService $recap,
        private readonly ReportExportService $exporter,
    ) {}

    public function index(Request $request): Response
    {
        $scope = $this->resolveScope($request);
        $filters = $this->resolveFilters($request, $scope);

        $data = $this->recap->build(
            $filters['month'],
            $filters['unit_id'],
            $filters['classroom_id'],
            $scope['allowed_classroom_ids'],
        );

        $page = max(1, $request->integer('page', 1));
        $perPage = 20;
        $total = count($data['rows']);
        $sliced = array_slice($data['rows'], ($page - 1) * $perPage, $perPage);
        $paginator = new LengthAwarePaginator($sliced, $total, $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $units = $scope['allowed_classroom_ids'] !== null
            ? collect()
            : Unit::query()
                ->where('is_active', true)
                ->when($scope['unit_id'] !== null, fn ($q) => $q->where('id', $scope['unit_id']))
                ->orderBy('code')
                ->get(['id', 'code', 'name']);

        $classrooms = Classroom::query()
            ->with('unit:id,code')
            ->where('is_active', true)
            ->when($activeYearId !== null, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->when($filters['unit_id'] !== null, fn ($q) => $q->where('unit_id', $filters['unit_id']))
            ->when($scope['allowed_classroom_ids'] !== null, fn ($q) => $q->whereIn('id', $scope['allowed_classroom_ids']))
            ->orderBy('grade')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'name'])
            ->map(fn (Classroom $c): array => [
                'id' => $c->id,
                'label' => ($c->unit->code ?? '').' · '.$c->name,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/reports/behavior-recap', [
            'filters' => [
                'month' => $filters['month'],
                'unit_id' => $filters['unit_id'] !== null ? (string) $filters['unit_id'] : '',
                'classroom_id' => $filters['classroom_id'] !== null ? (string) $filters['classroom_id'] : '',
            ],
            'monthLabel' => $data['month_label'],
            'summary' => $data['summary'],
            'attention' => $data['attention'],
            'rows' => [
                'data' => $sliced,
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
            'classrooms' => $classrooms,
            'canFilterUnit' => $scope['unit_id'] === null && $scope['allowed_classroom_ids'] === null,
        ]);
    }

    public function exportPdf(Request $request): HttpResponse
    {
        $scope = $this->resolveScope($request);
        $filters = $this->resolveFilters($request, $scope);

        $data = $this->recap->build(
            $filters['month'],
            $filters['unit_id'],
            $filters['classroom_id'],
            $scope['allowed_classroom_ids'],
        );

        return $this->exporter->toPdfResponse(
            "rekap-adab-{$filters['month']}.pdf",
            'Rekap Bulanan Adab Siswa',
            "Bulan {$data['month_label']}",
            $this->recap->exportHeaders(),
            $this->recap->exportRows($data['rows']),
            orientation: 'landscape',
        );
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $scope = $this->resolveScope($request);
        $filters = $this->resolveFilters($request, $scope);

        $data = $this->recap->build(
            $filters['month'],
            $filters['unit_id'],
            $filters['classroom_id'],
            $scope['allowed_classroom_ids'],
        );

        return $this->exporter->toXlsxResponse(
            "rekap-adab-{$filters['month']}.xlsx",
            $this->recap->exportHeaders(),
            $this->recap->exportRows($data['rows']),
            'Rekap Bulanan Adab Siswa',
            "Bulan {$data['month_label']}",
        );
    }

    /**
     * @return array{unit_id: int|null, allowed_classroom_ids: list<int>|null}
     */
    private function resolveScope(Request $request): array
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        if ($user->hasRole(Role::Admin->value)) {
            return ['unit_id' => null, 'allowed_classroom_ids' => null];
        }

        if ($user->hasRole(Role::UnitHead->value)) {
            $unitId = (int) ($user->staffProfile()->value('unit_id') ?? -1);

            return ['unit_id' => $unitId, 'allowed_classroom_ids' => null];
        }

        if ($user->hasRole(Role::Counselor->value)) {
            $unitId = $user->staffProfile()->value('unit_id');

            return ['unit_id' => $unitId !== null ? (int) $unitId : null, 'allowed_classroom_ids' => null];
        }

        if ($user->hasRole(Role::Teacher->value)) {
            $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
            $homeroomIds = array_values(Classroom::query()
                ->where('is_active', true)
                ->when($activeYearId !== null, fn ($q) => $q->where('academic_year_id', $activeYearId))
                ->where('homeroom_teacher_id', $user->id)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all());

            abort_if($homeroomIds === [], 403);

            return ['unit_id' => null, 'allowed_classroom_ids' => $homeroomIds];
        }

        abort(403);
    }

    /**
     * @param  array{unit_id: int|null, allowed_classroom_ids: list<int>|null}  $scope
     * @return array{month: string, unit_id: int|null, classroom_id: int|null}
     */
    private function resolveFilters(Request $request, array $scope): array
    {
        $rawMonth = trim((string) $request->string('month'));
        $month = preg_match('/^\d{4}-\d{2}$/', $rawMonth) === 1
            ? $rawMonth
            : CarbonImmutable::now(AppTimezone::name())->format('Y-m');

        $requestedUnitId = $request->filled('unit_id') ? $request->integer('unit_id') : null;
        if ($scope['unit_id'] !== null) {
            abort_if($requestedUnitId !== null && $requestedUnitId !== $scope['unit_id'], 403);
            $unitId = $scope['unit_id'];
        } else {
            $unitId = $requestedUnitId;
        }

        $classroomId = $request->filled('classroom_id') ? $request->integer('classroom_id') : null;
        if ($scope['allowed_classroom_ids'] !== null && $classroomId !== null) {
            abort_unless(in_array($classroomId, $scope['allowed_classroom_ids'], true), 403);
        }

        return [
            'month' => $month,
            'unit_id' => $unitId,
            'classroom_id' => $classroomId,
        ];
    }
}
