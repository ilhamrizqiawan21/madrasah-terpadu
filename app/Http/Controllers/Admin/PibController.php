<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\PibChapter;
use App\Models\PibMaterial;
use App\Models\PibScore;
use App\Models\PibSubchapter;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Quran\PibAssessmentService;
use App\Services\Quran\PibCurriculumService;
use App\Support\ClassroomScope;
use App\Support\TableExport;
use App\Support\UnitScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PibController extends Controller
{
    public function __construct(
        private readonly PibCurriculumService $curriculum,
        private readonly PibAssessmentService $assessment,
    ) {}

    public function index(Request $request): Response|SymfonyResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::QuranView->value), 403);

        $activeYear = AcademicYear::query()->where('is_active', true)->first();

        $chapterModels = PibChapter::query()
            ->with('subchapters.materials')
            ->orderBy('sort_order')
            ->get();

        // Node yang punya materi bernilai tidak bisa dihapus (ADR-083).
        $scored = $this->curriculum->scoredMaterialIds();
        $chapters = [];
        foreach ($chapterModels as $chapter) {
            $subchapters = [];
            $chapterScored = false;
            foreach ($chapter->subchapters as $subchapter) {
                $materials = [];
                $subScored = false;
                foreach ($subchapter->materials as $material) {
                    $isScored = isset($scored[$material->id]);
                    $subScored = $subScored || $isScored;
                    $materials[] = [
                        'id' => $material->id,
                        'name' => $material->name,
                        'weight' => $material->weight,
                        'scored' => $isScored,
                    ];
                }
                $chapterScored = $chapterScored || $subScored;
                $subchapters[] = [
                    'id' => $subchapter->id,
                    'name' => $subchapter->name,
                    'materials' => $materials,
                    'scored' => $subScored,
                ];
            }
            $chapters[] = [
                'id' => $chapter->id,
                'name' => $chapter->name,
                'subchapters' => $subchapters,
                'scored' => $chapterScored,
            ];
        }

        $classrooms = $activeYear !== null
            ? Classroom::query()
                ->with('unit:id,code')
                ->where('academic_year_id', $activeYear->id)
                ->where('is_active', true)
                ->when(($scope = ClassroomScope::classroomIds($actor, $activeYear->id)) !== null, fn ($q) => $q->whereIn('id', $scope))
                ->orderBy('grade')
                ->orderBy('name')
                ->get(['id', 'unit_id', 'grade', 'name'])
            : collect();

        $selectedClassroomId = $request->filled('classroom_id') && $classrooms->contains('id', $request->integer('classroom_id'))
            ? $request->integer('classroom_id')
            : $classrooms->first()?->id;

        $selectedMaterialId = $request->filled('material_id')
            ? $request->integer('material_id')
            : PibMaterial::query()->orderBy('id')->value('id');

        $students = [];
        if ($selectedClassroomId !== null && $activeYear !== null) {
            $enrollments = Enrollment::query()->activeStudents()
                ->with('student:id,nis,name')
                ->where('classroom_id', $selectedClassroomId)
                ->where('academic_year_id', $activeYear->id)
                ->get();

            $scoresByStudent = $selectedMaterialId !== null
                ? PibScore::query()
                    ->where('pib_material_id', $selectedMaterialId)
                    ->where('academic_year_id', $activeYear->id)
                    ->whereIn('student_id', $enrollments->pluck('student_id'))
                    ->get()
                    ->keyBy('student_id')
                : collect();

            $students = $enrollments
                ->sortBy(fn (Enrollment $e): string => $e->student->name)
                ->map(function (Enrollment $e) use ($scoresByStudent): array {
                    /** @var PibScore|null $s */
                    $s = $scoresByStudent->get($e->student_id);

                    return [
                        'student_id' => $e->student_id,
                        'nis' => $e->student->nis,
                        'name' => $e->student->name,
                        'mistakes' => $s?->mistakes,
                        'score' => $s?->score,
                    ];
                })
                ->values()
                ->all();
        }

        $exportClassroom = $classrooms->firstWhere('id', $selectedClassroomId);
        if ($exportClassroom !== null && $activeYear !== null) {
            $export = TableExport::respond(
                $request,
                'Nilai Praktik Ibadah (PIB)',
                'Rombel '.$exportClassroom->name.' · Tahun ajaran '.$activeYear->name,
                ['No', 'NIS', 'Nama siswa', ...array_values(($materials = PibMaterial::query()->orderBy('pib_subchapter_id')->orderBy('sort_order')->get(['id', 'name']))->pluck('name')->all()), 'Rata-rata'],
                function () use ($exportClassroom, $activeYear, $materials): array {
                    $enrolled = Enrollment::query()->activeStudents()->with('student:id,nis,name')->where('classroom_id', $exportClassroom->id)->where('academic_year_id', $activeYear->id)->get()
                        ->sortBy(fn (Enrollment $e): string => $e->student->name);
                    $scores = PibScore::query()->where('academic_year_id', $activeYear->id)->whereIn('student_id', $enrolled->pluck('student_id'))->get()
                        ->groupBy('student_id');

                    return TableExport::numbered($enrolled->map(function (Enrollment $e) use ($scores, $materials): array {
                        $byMaterial = $scores->get($e->student_id, collect())->keyBy('pib_material_id');
                        $values = $materials->map(fn (PibMaterial $m) => $byMaterial->get($m->id)?->score)->all();
                        $filled = array_filter($values, fn ($v): bool => $v !== null);

                        return [$e->student->nis, $e->student->name, ...$values, $filled === [] ? null : round(array_sum($filled) / count($filled), 1)];
                    }));
                },
            );
            if ($export !== null) {
                return $export;
            }
        }

        return Inertia::render('admin/quran/pib', [
            'chapters' => $chapters,
            'classrooms' => $classrooms->map(fn (Classroom $c): array => [
                'id' => $c->id,
                'label' => ($c->unit->code ?? '').' · '.$c->name,
            ])->values()->all(),
            'units' => Unit::query()->orderBy('name')->get(['id', 'code', 'name']),
            'selectedClassroomId' => $selectedClassroomId,
            'selectedMaterialId' => $selectedMaterialId !== null ? (int) $selectedMaterialId : null,
            'students' => $students,
            'canManage' => $actor->can(Permission::QuranManage->value),
            'canRecord' => $actor->can(Permission::QuranRecord->value),
        ]);
    }

    public function storeChapter(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::QuranManage->value), 403);

        $validated = $request->validate([
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $this->curriculum->createChapter(
            $actor,
            isset($validated['unit_id']) ? (int) $validated['unit_id'] : null,
            (string) $validated['name'],
        );

        return back()->with('success', 'Bab PIB berhasil ditambahkan.');
    }

    public function storeSubchapter(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::QuranManage->value), 403);

        $validated = $request->validate([
            'pib_chapter_id' => ['required', 'integer', 'exists:pib_chapters,id'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $chapter = PibChapter::query()->findOrFail((int) $validated['pib_chapter_id']);
        $this->curriculum->createSubchapter($actor, $chapter, (string) $validated['name']);

        return back()->with('success', 'Subbab PIB berhasil ditambahkan.');
    }

    public function storeMaterial(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::QuranManage->value), 403);

        $validated = $request->validate([
            'pib_subchapter_id' => ['required', 'integer', 'exists:pib_subchapters,id'],
            'name' => ['required', 'string', 'max:150'],
            'weight' => ['required', 'numeric', 'min:0.1', 'max:100'],
        ]);

        $sub = PibSubchapter::query()->findOrFail((int) $validated['pib_subchapter_id']);
        $this->curriculum->createMaterial($actor, $sub, (string) $validated['name'], (float) $validated['weight']);

        return back()->with('success', 'Materi PIB berhasil ditambahkan.');
    }

    public function updateChapter(Request $request, PibChapter $chapter): RedirectResponse
    {
        $actor = $this->manager($request, self::nullableInt($chapter->unit_id));
        $validated = $request->validate(['name' => ['required', 'string', 'max:150']]);
        $this->curriculum->updateChapter($actor, $chapter, (string) $validated['name']);

        return back()->with('success', 'Bab PIB berhasil diperbarui.');
    }

    public function updateSubchapter(Request $request, PibSubchapter $subchapter): RedirectResponse
    {
        $actor = $this->manager($request, $this->subchapterUnit($subchapter));
        $validated = $request->validate(['name' => ['required', 'string', 'max:150']]);
        $this->curriculum->updateSubchapter($actor, $subchapter, (string) $validated['name']);

        return back()->with('success', 'Subbab PIB berhasil diperbarui.');
    }

    public function updateMaterial(Request $request, PibMaterial $material): RedirectResponse
    {
        $actor = $this->manager($request, $this->materialUnit($material));
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'weight' => ['required', 'numeric', 'min:0.1', 'max:100'],
        ]);
        $this->curriculum->updateMaterial($actor, $material, (string) $validated['name'], (float) $validated['weight']);

        return back()->with('success', 'Materi PIB berhasil diperbarui.');
    }

    public function destroyChapter(Request $request, PibChapter $chapter): RedirectResponse
    {
        $this->curriculum->deleteChapter($this->manager($request, self::nullableInt($chapter->unit_id)), $chapter);

        return back()->with('success', 'Bab PIB dihapus.');
    }

    public function destroySubchapter(Request $request, PibSubchapter $subchapter): RedirectResponse
    {
        $this->curriculum->deleteSubchapter($this->manager($request, $this->subchapterUnit($subchapter)), $subchapter);

        return back()->with('success', 'Subbab PIB dihapus.');
    }

    public function destroyMaterial(Request $request, PibMaterial $material): RedirectResponse
    {
        $this->curriculum->deleteMaterial($this->manager($request, $this->materialUnit($material)), $material);

        return back()->with('success', 'Materi PIB dihapus.');
    }

    /**
     * Pengelola kurikulum PIB untuk bab milik unit $unitId: izin kelola + cakupan unit
     * (bab semua unit hanya oleh pengguna tanpa ikatan unit), ADR-083.
     */
    private function manager(Request $request, ?int $unitId): User
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::QuranManage->value), 403);
        abort_unless(UnitScope::allows($actor, $unitId), 403);

        return $actor;
    }

    private function subchapterUnit(PibSubchapter $subchapter): ?int
    {
        return self::nullableInt($subchapter->chapter()->value('unit_id'));
    }

    private function materialUnit(PibMaterial $material): ?int
    {
        return self::nullableInt(PibChapter::query()
            ->whereKey(PibSubchapter::query()->whereKey($material->pib_subchapter_id)->select('pib_chapter_id'))
            ->value('unit_id'));
    }

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    public function storeScore(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::QuranRecord->value), 403);

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'pib_material_id' => ['required', 'integer', 'exists:pib_materials,id'],
            'mistakes' => ['required', 'integer', 'min:0', 'max:90'],
        ]);

        $year = AcademicYear::query()->where('is_active', true)->first();
        if ($year === null) {
            throw ValidationException::withMessages(['student_id' => 'Belum ada tahun ajaran aktif.']);
        }

        $student = Student::query()->findOrFail((int) $validated['student_id']);
        $allowed = ClassroomScope::studentIds($actor, $year->id);
        abort_unless($allowed === null || in_array($student->id, $allowed, true), 403);
        $material = PibMaterial::query()->findOrFail((int) $validated['pib_material_id']);

        $score = $this->assessment->recordScore($actor, $student, $material, $year, (int) $validated['mistakes']);

        return back()->with('success', "Nilai PIB {$student->name}: {$score->score} ({$score->mistakes} salah).");
    }
}
