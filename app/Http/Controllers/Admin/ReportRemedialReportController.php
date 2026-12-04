<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\ReportTerm;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\RemedialReportService;
use App\Support\TableExport;
use App\Support\UnitScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Remedial Kelas (wali kelas) & Rekap Remedial (pemantau) (ADR-051 / T-2104).
 */
final class ReportRemedialReportController extends Controller
{
    public function __construct(
        private readonly RemedialReportService $reports,
    ) {}

    public function classroom(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $term = ReportTerm::tryFrom($request->string('term')->toString()) ?? ReportTerm::Mid;

        $classroomsQuery = Classroom::query()
            ->with('unit:id,code')
            ->when($activeYearId !== null, static fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->orderBy('unit_id')
            ->orderBy('grade')
            ->orderBy('name');

        if (! $actor->can(Permission::GradesManage->value)) {
            $classroomsQuery->where('homeroom_teacher_id', $actor->id);
        } else {
            $boundUnit = UnitScope::boundUnitId($actor);
            if ($boundUnit !== null) {
                $classroomsQuery->where('unit_id', $boundUnit);
            }
        }

        $classrooms = $classroomsQuery->get();
        $requestedId = $request->integer('classroom_id') ?: null;

        if ($requestedId !== null) {
            $selected = $classrooms->firstWhere('id', $requestedId);
            abort_if($selected === null, 403, 'Anda tidak berhak melihat remedial rombel ini.');
        } else {
            $selected = $classrooms->first();
        }

        $matrix = $selected !== null
            ? $this->reports->classroomMatrix($selected, $term)
            : ['unscored_count' => 0, 'rows' => []];

        return Inertia::render('admin/remedial/classroom', [
            'classrooms' => $classrooms->map(static fn (Classroom $c): array => [
                'value' => (string) $c->id,
                'label' => "{$c->unit->code} · {$c->name}",
            ])->values()->all(),
            'selectedClassroomId' => $selected?->id,
            'term' => $term->value,
            'unscoredCount' => $matrix['unscored_count'],
            'rows' => $matrix['rows'],
        ]);
    }

    public function recap(Request $request): Response|SymfonyResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $term = ReportTerm::tryFrom($request->string('term')->toString()) ?? ReportTerm::Mid;

        $boundUnit = UnitScope::boundUnitId($actor);
        $requestedUnit = $request->integer('unit_id') ?: null;
        if ($boundUnit !== null && $requestedUnit !== null && $requestedUnit !== $boundUnit) {
            abort(403, 'Anda tidak berhak melihat rekap remedial unit lain.');
        }
        $unitId = $boundUnit ?? $requestedUnit;

        $recap = $this->reports->monitorRecap($unitId, $term, $activeYearId !== null ? (int) $activeYearId : null);

        $export = TableExport::respond(
            $request,
            'Rekap Remedial Rapor',
            "Jenis rapor: {$term->label()}",
            ['No', 'Unit', 'Rombel', 'Mapel', 'Guru', 'Program', 'Peserta', 'Dinilai', 'Tuntas', 'Belum tuntas'],
            static fn (): array => TableExport::numbered(collect($recap['rows'])->map(static fn (array $r): array => [
                $r['unit'],
                $r['classroom'],
                $r['subject'],
                $r['teacher'],
                $r['programs'],
                $r['participants'],
                $r['scored'],
                $r['passed'],
                $r['not_passed'],
            ])),
            'landscape',
        );
        if ($export !== null) {
            return $export;
        }

        $unitOptions = Unit::query()
            ->when($boundUnit !== null, static fn ($q) => $q->whereKey($boundUnit))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(static fn (Unit $u): array => ['value' => (string) $u->id, 'label' => "{$u->code} · {$u->name}"])
            ->values()
            ->all();

        return Inertia::render('admin/remedial/recap', [
            'summary' => $recap['summary'],
            'rows' => $recap['rows'],
            'filters' => [
                'unit_id' => $unitId,
                'term' => $term->value,
            ],
            'units' => $unitOptions,
            'canChooseUnit' => $boundUnit === null,
        ]);
    }
}
