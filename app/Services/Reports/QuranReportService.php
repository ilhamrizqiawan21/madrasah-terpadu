<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\MemorizationRecord;
use App\Models\MemorizationTarget;
use App\Models\MemorizedAyah;
use App\Models\PibScore;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan hafalan & PIB per periode: rekap setoran per siswa (build) dan grafik capaian target serta lulus/belum lulus (charts).
 */
class QuranReportService
{
    /**
     * @return array{
     *     headers: list<string>,
     *     rows: list<array<string, string|int|float>>,
     *     summary: array{deposits: int, passed: int, avg_score: float, pib_scores: int, avg_pib: float}
     * }
     */
    public function build(
        string $mode,
        ?int $unitId,
        ?int $classroomId,
        string $dateFrom,
        string $dateTo,
    ): array {
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $studentFilter = $this->studentScope($unitId, $classroomId, $activeYearId);

        $records = MemorizationRecord::query()
            ->with(['student:id,nis,name,unit_id', 'student.unit:id,code', 'teacher:id,name'])
            ->whereBetween('recorded_on', [$dateFrom, $dateTo.' 23:59:59'])
            ->whereHas('student', $studentFilter)
            ->orderByDesc('recorded_on')
            ->orderByDesc('id')
            ->get();

        $pibScores = PibScore::query()
            ->with(['student:id,nis,name,unit_id', 'material:id,pib_subchapter_id,name', 'material.subchapter:id,pib_chapter_id,name', 'material.subchapter.chapter:id,name'])
            ->when($activeYearId !== null, fn (Builder $q) => $q->where('academic_year_id', $activeYearId))
            ->whereHas('student', $studentFilter)
            ->get();

        $deposits = $records->count();
        $passed = $records->where('passed', true)->count();
        $avgScore = $deposits > 0 ? round((float) $records->avg('final_score'), 1) : 0.0;
        $pibCount = $pibScores->count();
        $avgPib = $pibCount > 0 ? round((float) $pibScores->avg('score'), 1) : 0.0;

        $summary = [
            'deposits' => $deposits,
            'passed' => $passed,
            'avg_score' => $avgScore,
            'pib_scores' => $pibCount,
            'avg_pib' => $avgPib,
        ];

        $result = match ($mode) {
            'teacher' => $this->byTeacher($records),
            'pib' => $this->byPib($pibScores),
            default => $this->byClassroom($unitId, $classroomId, $activeYearId, $records, $pibScores),
        };

        return [
            'headers' => $result['headers'],
            'rows' => $result['rows'],
            'summary' => $summary,
        ];
    }

    /**
     * Data grafik: capaian target hafalan per rombel tahun ajaran aktif (ayat target yang sudah
     * dihafal dan materi hadits/doa target yang sudah lulus, dijumlah seluruh siswa rombel; aturan
     * sama dengan MemorizationProgressService) dan setoran lulus/belum lulus per hari atau per bulan.
     *
     * @return array{
     *     classrooms: list<array{label: string, students: int, quran_done: int, quran_target: int, material_done: int, material_target: int}>,
     *     granularity: 'day'|'month',
     *     timeline: list<array{key: string, passed: int, failed: int}>
     * }
     */
    public function charts(?int $unitId, ?int $classroomId, string $dateFrom, string $dateTo): array
    {
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        return [
            'classrooms' => $activeYearId !== null ? $this->targetProgress($unitId, $classroomId, (int) $activeYearId) : [],
            ...$this->depositTimeline($unitId, $classroomId, $activeYearId, $dateFrom, $dateTo),
        ];
    }

    /**
     * @return list<array{label: string, students: int, quran_done: int, quran_target: int, material_done: int, material_target: int}>
     */
    private function targetProgress(?int $unitId, ?int $classroomId, int $yearId): array
    {
        $enrollments = Enrollment::query()
            ->with(['classroom:id,unit_id,grade,name', 'classroom.unit:id,code'])
            ->whereHas('student', fn (Builder $q) => $q->where('status', StudentStatus::Active->value))
            ->where('academic_year_id', $yearId)
            ->whereHas('classroom', fn (Builder $q) => $q
                ->where('is_active', true)
                ->when($unitId !== null, fn (Builder $c) => $c->where('unit_id', $unitId))
                ->when($classroomId !== null, fn (Builder $c) => $c->whereKey($classroomId)))
            ->get(['student_id', 'classroom_id']);

        if ($enrollments->isEmpty()) {
            return [];
        }

        $targets = MemorizationTarget::query()
            ->active()
            ->where('academic_year_id', $yearId)
            ->whereIn('unit_id', $enrollments->pluck('classroom.unit_id')->unique()->all())
            ->get()
            ->groupBy(fn (MemorizationTarget $t): string => $t->unit_id.'|'.$t->grade);

        // Target per (unit, tingkat): kunci ayat "surah:ayat" dan id materi hadits/doa.
        $targetSets = [];
        foreach ($targets as $key => $group) {
            $ayahs = [];
            $materials = [];
            foreach ($group as $target) {
                if ($target->kind === 'quran') {
                    foreach ($target->ranges ?? [] as $r) {
                        for ($a = $r['ayah_from']; $a <= $r['ayah_to']; $a++) {
                            $ayahs[$r['surah'].':'.$a] = true;
                        }
                    }
                } elseif (in_array($target->kind, ['hadith', 'prayer'], true)) {
                    foreach ($target->material_ids ?? [] as $id) {
                        $materials[(int) $id] = true;
                    }
                }
            }
            $targetSets[$key] = ['ayahs' => $ayahs, 'materials' => $materials];
        }

        $studentIds = $enrollments->pluck('student_id')->all();
        $memorized = MemorizedAyah::query()
            ->whereIn('student_id', $studentIds)
            ->get(['student_id', 'surah', 'ayah'])
            ->groupBy('student_id')
            ->map(fn (Collection $g): array => $g->mapWithKeys(fn (MemorizedAyah $m): array => [$m->surah.':'.$m->ayah => true])->all());
        $passedMaterials = MemorizationRecord::query()
            ->whereIn('student_id', $studentIds)
            ->whereIn('kind', ['hadith', 'prayer'])
            ->where('passed', true)
            ->whereNotNull('memorization_material_id')
            ->get(['student_id', 'memorization_material_id'])
            ->groupBy('student_id')
            ->map(fn (Collection $g): array => $g->mapWithKeys(fn (MemorizationRecord $r): array => [(int) $r->memorization_material_id => true])->all());

        $rows = [];
        foreach ($enrollments->groupBy('classroom_id') as $group) {
            /** @var Enrollment $first */
            $first = $group->first();
            $classroom = $first->classroom;
            $set = $targetSets[$classroom->unit_id.'|'.$classroom->grade] ?? ['ayahs' => [], 'materials' => []];
            $row = [
                'label' => ($classroom->unit->code ?? '-').' · '.$classroom->name,
                'students' => $group->count(),
                'quran_done' => 0,
                'quran_target' => count($set['ayahs']) * $group->count(),
                'material_done' => 0,
                'material_target' => count($set['materials']) * $group->count(),
            ];
            foreach ($group as $enrollment) {
                $row['quran_done'] += count(array_intersect_key($set['ayahs'], $memorized->get($enrollment->student_id, [])));
                $row['material_done'] += count(array_intersect_key($set['materials'], $passedMaterials->get($enrollment->student_id, [])));
            }
            $rows[] = $row;
        }

        usort($rows, fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

        return $rows;
    }

    /**
     * @return array{granularity: 'day'|'month', timeline: list<array{key: string, passed: int, failed: int}>}
     */
    private function depositTimeline(?int $unitId, ?int $classroomId, ?int $activeYearId, string $dateFrom, string $dateTo): array
    {
        $from = CarbonImmutable::parse($dateFrom);
        $to = CarbonImmutable::parse($dateTo);
        if ($to->lessThan($from)) {
            return ['granularity' => 'day', 'timeline' => []];
        }
        $daily = $from->diffInDays($to) < 31;

        $timeline = [];
        for ($cursor = $daily ? $from : $from->startOfMonth(); $cursor->lessThanOrEqualTo($to); $cursor = $daily ? $cursor->addDay() : $cursor->addMonth()) {
            $key = $daily ? $cursor->toDateString() : $cursor->format('Y-m');
            $timeline[$key] = ['key' => $key, 'passed' => 0, 'failed' => 0];
        }

        $records = MemorizationRecord::query()
            ->whereBetween('recorded_on', [$dateFrom, $dateTo.' 23:59:59'])
            ->whereHas('student', $this->studentScope($unitId, $classroomId, $activeYearId))
            ->get(['recorded_on', 'passed']);

        foreach ($records as $record) {
            $key = $daily ? $record->recorded_on->toDateString() : $record->recorded_on->format('Y-m');
            if (isset($timeline[$key])) {
                $timeline[$key][$record->passed ? 'passed' : 'failed']++;
            }
        }

        return ['granularity' => $daily ? 'day' : 'month', 'timeline' => array_values($timeline)];
    }

    /**
     * @param  Collection<int, MemorizationRecord>  $records
     * @param  Collection<int, PibScore>  $pibScores
     * @return array{headers: list<string>, rows: list<array<string, string|int|float>>}
     */
    private function byClassroom(
        ?int $unitId,
        ?int $classroomId,
        ?int $activeYearId,
        Collection $records,
        Collection $pibScores,
    ): array {
        $classrooms = Classroom::query()
            ->with('unit:id,code')
            ->where('is_active', true)
            ->when($activeYearId !== null, fn (Builder $q) => $q->where('academic_year_id', $activeYearId))
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($classroomId !== null, fn (Builder $q) => $q->whereKey($classroomId))
            ->orderBy('grade')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'name']);

        $enrollmentsByClass = Enrollment::query()
            ->whereHas('student', fn (Builder $q) => $q->where('status', StudentStatus::Active->value))
            ->when($activeYearId !== null, fn (Builder $q) => $q->where('academic_year_id', $activeYearId))
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->get(['student_id', 'classroom_id'])
            ->groupBy('classroom_id');

        $recordsByStudent = $records->groupBy('student_id');
        $pibByStudent = $pibScores->groupBy('student_id');

        $rows = [];
        foreach ($classrooms as $classroom) {
            $studentIds = $enrollmentsByClass->get($classroom->id, collect())->pluck('student_id');
            $classRecords = $studentIds->flatMap(fn (int $id) => $recordsByStudent->get($id, collect()));
            $classPibs = $studentIds->flatMap(fn (int $id) => $pibByStudent->get($id, collect()));

            $count = $classRecords->count();
            $passedCount = $classRecords->where('passed', true)->count();
            $avgMem = $count > 0 ? round((float) $classRecords->avg('final_score'), 1) : 0.0;
            $pibCount = $classPibs->count();
            $avgPib = $pibCount > 0 ? round((float) $classPibs->avg('score'), 1) : 0.0;

            $rows[] = [
                'id' => $classroom->id,
                'unit_code' => $classroom->unit->code ?? '-',
                'classroom_name' => $classroom->name,
                'student_count' => $studentIds->count(),
                'deposits' => $count,
                'passed' => $passedCount,
                'avg_score' => $avgMem,
                'pib_count' => $pibCount,
                'avg_pib' => $avgPib,
            ];
        }

        return [
            'headers' => ['Unit', 'Rombel', 'Siswa', 'Setoran', 'Lulus', 'Rata-rata Hafalan', 'Nilai PIB', 'Rata-rata PIB'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  Collection<int, MemorizationRecord>  $records
     * @return array{headers: list<string>, rows: list<array<string, string|int|float>>}
     */
    private function byTeacher(Collection $records): array
    {
        $grouped = $records->groupBy('teacher_id');
        $rows = [];

        foreach ($grouped as $teacherId => $items) {
            /** @var MemorizationRecord $first */
            $first = $items->first();
            $count = $items->count();

            $rows[] = [
                'id' => (int) $teacherId,
                'teacher_name' => $first->teacher->name,
                'student_count' => $items->pluck('student_id')->unique()->count(),
                'deposits' => $count,
                'passed' => $items->where('passed', true)->count(),
                'avg_score' => $count > 0 ? round((float) $items->avg('final_score'), 1) : 0.0,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['deposits'] <=> $a['deposits']);

        return [
            'headers' => ['Guru', 'Siswa Unik', 'Jumlah Setoran', 'Lulus', 'Rata-rata Nilai'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  Collection<int, PibScore>  $pibScores
     * @return array{headers: list<string>, rows: list<array<string, string|int|float>>}
     */
    private function byPib(Collection $pibScores): array
    {
        $grouped = $pibScores->groupBy('pib_material_id');
        $rows = [];

        foreach ($grouped as $materialId => $items) {
            /** @var PibScore $first */
            $first = $items->first();
            $count = $items->count();

            $rows[] = [
                'id' => (int) $materialId,
                'chapter' => $first->material->subchapter->chapter->name ?? '-',
                'subchapter' => $first->material->subchapter->name ?? '-',
                'material' => $first->material->name ?? '-',
                'student_count' => $count,
                'avg_mistakes' => $count > 0 ? round((float) $items->avg('mistakes'), 1) : 0.0,
                'avg_score' => $count > 0 ? round((float) $items->avg('score'), 1) : 0.0,
            ];
        }

        return [
            'headers' => ['Bab', 'Subbab', 'Materi / Komponen', 'Siswa Dinilai', 'Rata-rata Salah', 'Rata-rata Nilai'],
            'rows' => $rows,
        ];
    }

    /**
     * @return \Closure(Builder<Student>): void
     */
    private function studentScope(?int $unitId, ?int $classroomId, ?int $activeYearId): \Closure
    {
        return function (Builder $q) use ($unitId, $classroomId, $activeYearId): void {
            $q->when($unitId !== null, fn (Builder $s) => $s->where('unit_id', $unitId))
                ->when($classroomId !== null, function (Builder $s) use ($classroomId, $activeYearId): void {
                    $s->whereHas('enrollments', fn (Builder $e) => $e
                        ->where('classroom_id', $classroomId)
                        ->when($activeYearId !== null, fn (Builder $y) => $y->where('academic_year_id', $activeYearId)));
                });
        };
    }
}
