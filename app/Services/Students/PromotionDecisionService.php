<?php

declare(strict_types=1);

namespace App\Services\Students;

use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Graduation;
use App\Models\PromotionDecision;
use App\Models\PromotionRound;
use App\Models\PromotionSubmission;
use App\Models\User;
use App\Services\Academic\GraduationService;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * U-15: wali kelas memutuskan kenaikan/kelulusan rombelnya, admin membuka periode dan
 * bisa membuka kembali pengajuan, kepala unit hanya meninjau.
 */
final class PromotionDecisionService
{
    public function __construct(
        private readonly GraduationService $graduations,
        private readonly AuditLogger $audit,
    ) {}

    public function isRoundOpen(int $academicYearId): bool
    {
        return PromotionRound::query()->where('academic_year_id', $academicYearId)->exists();
    }

    public function open(AcademicYear $year, User $actor): void
    {
        $round = PromotionRound::query()->firstOrCreate(
            ['academic_year_id' => $year->id],
            ['opened_by' => $actor->id, 'opened_at' => now()],
        );
        if ($round->wasRecentlyCreated) {
            $this->audit->record('promotion_round.opened', $round, null, ['academic_year_id' => $year->id], $actor->id);
        }
    }

    /** Tingkat akhir unit (urutan terakhir data induk tingkat) → keputusan lulus/tidak lulus. */
    public function isFinalGrade(Classroom $classroom): bool
    {
        $last = GradeLevel::query()->where('unit_id', $classroom->unit_id)->orderByDesc('sort_order')->value('name');

        return $last !== null && (string) $last === (string) $classroom->grade;
    }

    /** @return list<string> */
    public function allowedDecisions(Classroom $classroom): array
    {
        return $this->isFinalGrade($classroom)
            ? [PromotionDecision::GRADUATE, PromotionDecision::NOT_GRADUATE]
            : [PromotionDecision::PROMOTE, PromotionDecision::RETAIN];
    }

    public function submission(Classroom $classroom): ?PromotionSubmission
    {
        return PromotionSubmission::query()->where('classroom_id', $classroom->id)->first();
    }

    public function isSubmitted(Classroom $classroom): bool
    {
        return $this->submission($classroom)?->submitted_at !== null;
    }

    /**
     * Daftar siswa aktif rombel beserta keputusannya; belum diisi = keputusan bawaan (naik/lulus).
     *
     * @return list<array{student_id: int, nis: string, name: string, decision: string, note: string|null, saved: bool}>
     */
    public function roster(Classroom $classroom): array
    {
        $default = $this->allowedDecisions($classroom)[0];
        $decisions = PromotionDecision::query()
            ->where('classroom_id', $classroom->id)
            ->get()
            ->keyBy('student_id');

        return array_values(Enrollment::query()
            ->with('student:id,nis,name,status')
            ->where('classroom_id', $classroom->id)
            ->where('academic_year_id', $classroom->academic_year_id)
            ->get()
            ->filter(fn (Enrollment $e): bool => $e->student->status === StudentStatus::Active)
            ->sortBy(fn (Enrollment $e): string => $e->student->name)
            ->values()
            ->map(function (Enrollment $e) use ($decisions, $default): array {
                $d = $decisions->get($e->student_id);

                return [
                    'student_id' => $e->student_id,
                    'nis' => (string) $e->student->nis,
                    'name' => $e->student->name,
                    'decision' => $d->decision ?? $default,
                    'note' => $d?->note,
                    'saved' => $d !== null,
                ];
            })
            ->all());
    }

    /**
     * Simpan (dan bila $submit, ajukan + kunci) keputusan wali kelas.
     *
     * @param  array<int, array{decision: string, note?: string|null}>  $entries  kunci = student_id
     */
    public function save(Classroom $classroom, array $entries, User $actor, bool $submit): void
    {
        if ($classroom->homeroom_teacher_id !== $actor->id) {
            abort(403, 'Hanya wali kelas rombel ini yang dapat memutuskan.');
        }
        if (! $this->isRoundOpen($classroom->academic_year_id)) {
            throw ValidationException::withMessages(['entries' => 'Periode keputusan kenaikan kelas belum dibuka admin.']);
        }
        if ($this->isSubmitted($classroom)) {
            throw ValidationException::withMessages(['entries' => 'Keputusan rombel ini sudah diajukan. Minta admin membuka kembali bila perlu diubah.']);
        }

        $allowed = $this->allowedDecisions($classroom);
        $roster = collect($this->roster($classroom))->keyBy('student_id');
        $errors = [];
        foreach ($entries as $studentId => $entry) {
            if (! $roster->has($studentId)) {
                $errors["entries.{$studentId}.decision"] = 'Siswa bukan anggota rombel ini.';

                continue;
            }
            if (! in_array($entry['decision'], $allowed, true)) {
                $errors["entries.{$studentId}.decision"] = 'Pilihan keputusan tidak berlaku untuk tingkat ini.';
            }
            if (in_array($entry['decision'], PromotionDecision::NEEDS_NOTE, true) && trim((string) ($entry['note'] ?? '')) === '') {
                $errors["entries.{$studentId}.note"] = 'Catatan wajib diisi untuk '.mb_strtolower(PromotionDecision::LABELS[$entry['decision']]).'.';
            }
        }
        if ($submit && $roster->keys()->diff(array_keys($entries))->isNotEmpty()) {
            $errors['entries'] = 'Semua siswa harus diputuskan sebelum diajukan.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($classroom, $entries, $actor, $submit): void {
            foreach ($entries as $studentId => $entry) {
                $note = trim((string) ($entry['note'] ?? ''));
                PromotionDecision::query()->updateOrCreate(
                    ['student_id' => $studentId, 'academic_year_id' => $classroom->academic_year_id],
                    [
                        'classroom_id' => $classroom->id,
                        'decision' => $entry['decision'],
                        'note' => $note === '' ? null : $note,
                        'decided_by' => $actor->id,
                        'decided_at' => now(),
                    ],
                );
            }

            if (! $submit) {
                return;
            }

            $submission = PromotionSubmission::query()->updateOrCreate(
                ['classroom_id' => $classroom->id],
                ['submitted_by' => $actor->id, 'submitted_at' => now()],
            );
            $this->audit->record('promotion.submitted', $submission, null, ['classroom_id' => $classroom->id, 'students' => count($entries)], $actor->id);

            // Tingkat akhir: keputusan wali langsung menjadi status kelulusan (SKL hanya untuk yang lulus).
            if ($this->isFinalGrade($classroom)) {
                $year = AcademicYear::query()->findOrFail($classroom->academic_year_id);
                $students = Enrollment::query()->with('student')->where('classroom_id', $classroom->id)->get()->pluck('student')->keyBy('id');
                foreach ($entries as $studentId => $entry) {
                    $student = $students->get($studentId);
                    if ($student !== null) {
                        $this->graduations->decide(
                            $student,
                            $year,
                            $entry['decision'] === PromotionDecision::GRADUATE ? Graduation::PASSED : Graduation::FAILED,
                            $actor,
                        );
                    }
                }
            }
        });
    }

    /** Admin membuka kembali pengajuan agar wali kelas bisa mengubah keputusannya. */
    public function reopen(Classroom $classroom, string $reason, User $actor): void
    {
        $submission = $this->submission($classroom);
        if ($submission?->submitted_at === null) {
            throw ValidationException::withMessages(['reason' => 'Rombel ini belum mengajukan keputusan.']);
        }

        $before = ['submitted_at' => $submission->submitted_at->toIso8601String()];
        $submission->update([
            'submitted_at' => null,
            'submitted_by' => null,
            'reopened_by' => $actor->id,
            'reopened_at' => now(),
            'reopen_reason' => $reason,
        ]);
        $this->audit->record('promotion.reopened', $submission, $before, ['reason' => $reason], $actor->id);
    }

    /**
     * Rekap per rombel untuk admin dan kepala unit.
     *
     * @return list<array{classroom_id: int, classroom: string, homeroom: string|null, final_grade: bool, students: int, submitted: bool, submitted_at: string|null, counts: array<string, int>, notes: list<array{name: string, decision: string, note: string}>}>
     */
    public function summary(int $academicYearId, ?int $unitId): array
    {
        $classrooms = Classroom::query()
            ->with('homeroomTeacher:id,name')
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->orderBy('grade')
            ->orderBy('name')
            ->get();
        $submissions = PromotionSubmission::query()->whereIn('classroom_id', $classrooms->pluck('id'))->get()->keyBy('classroom_id');
        $decisions = PromotionDecision::query()->with('student:id,name')->whereIn('classroom_id', $classrooms->pluck('id'))->get()->groupBy('classroom_id');
        $sizes = Enrollment::query()
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->whereHas('student', fn ($q) => $q->where('status', StudentStatus::Active))
            ->selectRaw('classroom_id, count(*) as n')
            ->groupBy('classroom_id')
            ->pluck('n', 'classroom_id');

        return array_values($classrooms->map(function (Classroom $c) use ($submissions, $decisions, $sizes): array {
            $rows = $decisions->get($c->id, collect());
            $counts = array_fill_keys(array_keys(PromotionDecision::LABELS), 0);
            foreach ($rows as $d) {
                $counts[$d->decision] = ($counts[$d->decision] ?? 0) + 1;
            }
            $submittedAt = $submissions->get($c->id)?->submitted_at;

            return [
                'classroom_id' => $c->id,
                'classroom' => $c->name,
                'homeroom' => $c->homeroomTeacher?->name,
                'final_grade' => $this->isFinalGrade($c),
                'students' => (int) ($sizes[$c->id] ?? 0),
                'submitted' => $submittedAt !== null,
                'submitted_at' => $submittedAt?->toIso8601String(),
                'counts' => $counts,
                'notes' => array_values($rows->filter(fn (PromotionDecision $d): bool => $d->note !== null)
                    ->map(fn (PromotionDecision $d): array => ['name' => $d->student->name, 'decision' => PromotionDecision::LABELS[$d->decision], 'note' => (string) $d->note])
                    ->all()),
            ];
        })->all());
    }

    /** @return array<int, string> student_id => keputusan, hanya untuk rombel yang sudah diajukan */
    public function submittedDecisions(Classroom $classroom): array
    {
        if (! $this->isSubmitted($classroom)) {
            return [];
        }

        return PromotionDecision::query()
            ->where('classroom_id', $classroom->id)
            ->pluck('decision', 'student_id')
            ->map(fn ($d): string => (string) $d)
            ->all();
    }
}
