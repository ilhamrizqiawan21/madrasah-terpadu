<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\PromotionDecision;
use App\Models\User;
use App\Services\Students\PromotionDecisionService;
use App\Support\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U-15: halaman wali kelas "Keputusan Kenaikan Kelas" + aksi admin (buka periode, buka kembali).
 */
class PromotionDecisionController extends Controller
{
    public function __construct(private readonly PromotionDecisionService $service) {}

    public function index(Request $request): Response
    {
        $user = $this->actor($request);
        // Semester dari pemilih sekolah (sama dengan e-rapor & Kenaikan Kelas); bawaan semester aktif.
        $yearId = SchoolContext::resolve($request->session())['academicYearId'];
        $year = ($yearId !== null ? AcademicYear::query()->find($yearId) : null)
            ?? AcademicYear::query()->where('is_active', true)->first();
        $classrooms = $year === null ? collect() : Classroom::query()
            ->where('homeroom_teacher_id', $user->id)
            ->where('academic_year_id', $year->id)
            ->orderBy('name')
            ->get();
        $classroom = $classrooms->firstWhere('id', $request->integer('classroom')) ?? $classrooms->first();
        $submission = $classroom === null ? null : $this->service->submission($classroom);

        return Inertia::render('admin/students/promotion-decisions', [
            'yearLabel' => $year?->label(),
            'classrooms' => $classrooms->map(fn (Classroom $c): array => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'classroom' => $classroom === null ? null : [
                'id' => $classroom->id,
                'name' => $classroom->name,
                'final_grade' => $this->service->isFinalGrade($classroom),
            ],
            'roundOpen' => $year !== null && $this->service->isRoundOpen($year->id),
            'submitted' => $submission?->submitted_at !== null,
            'submittedAt' => $submission?->submitted_at?->toIso8601String(),
            'reopenReason' => $submission?->submitted_at === null ? $submission?->reopen_reason : null,
            'decisionOptions' => $classroom === null ? [] : array_map(
                fn (string $d): array => ['value' => $d, 'label' => PromotionDecision::LABELS[$d], 'needs_note' => in_array($d, PromotionDecision::NEEDS_NOTE, true)],
                $this->service->allowedDecisions($classroom),
            ),
            'roster' => $classroom === null ? [] : $this->service->roster($classroom),
        ]);
    }

    public function save(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $request->validate([
            'entries' => ['required', 'array', 'max:200'],
            'entries.*.decision' => ['required', Rule::in(array_keys(PromotionDecision::LABELS))],
            'entries.*.note' => ['nullable', 'string', 'max:300'],
            'submit' => ['required', 'boolean'],
        ], [], ['entries' => 'keputusan siswa']);

        /** @var array<int, array{decision: string, note?: string|null}> $entries */
        $entries = [];
        foreach ($data['entries'] as $studentId => $entry) {
            $entries[(int) $studentId] = ['decision' => (string) $entry['decision'], 'note' => $entry['note'] ?? null];
        }
        $submit = (bool) $data['submit'];
        $this->service->save($classroom, $entries, $this->actor($request), $submit);

        Inertia::flash('toast', ['type' => 'success', 'message' => $submit
            ? "Keputusan rombel {$classroom->name} diajukan."
            : 'Keputusan tersimpan sebagai draf.']);

        return back();
    }

    /** Admin: buka periode keputusan untuk tahun ajaran asal kenaikan. */
    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate(['academic_year_id' => ['required', 'integer', 'exists:academic_years,id']]);
        $year = AcademicYear::query()->findOrFail((int) $data['academic_year_id']);
        $this->service->open($year, $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Wali kelas kini dapat memutuskan kenaikan kelas {$year->label()}."]);

        return back();
    }

    /** Admin: buka kembali pengajuan satu rombel. */
    public function reopen(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']], [], ['reason' => 'alasan']);
        $this->service->reopen($classroom, (string) $data['reason'], $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Pengajuan {$classroom->name} dibuka kembali untuk wali kelas."]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
