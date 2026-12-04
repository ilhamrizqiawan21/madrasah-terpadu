<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\RemedialParticipantStatus;
use App\Enums\ReportTerm;
use App\Models\Classroom;
use App\Models\RemedialParticipant;
use App\Models\RemedialProgram;
use Illuminate\Support\Collection;

/**
 * Kueri baca-saja untuk Remedial Kelas (wali kelas) dan Rekap Remedial (pemantau) (ADR-051 / T-2104).
 */
final class RemedialReportService
{
    public function __construct(
        private readonly RemedialService $remedial,
    ) {}

    /**
     * Daftar peserta remedial pada satu rombel (wali kelas).
     *
     * @return array{
     *   unscored_count: int,
     *   rows: list<array{
     *     participant_id: int,
     *     student_name: string,
     *     nis: string,
     *     subject: string,
     *     component_label: string,
     *     method_label: string,
     *     attempt: int,
     *     original_score: string|null,
     *     applied_score: string|null,
     *     kktp: int,
     *     status: string,
     *     status_label: string,
     *     scheduled_on: string|null
     *   }>
     * }
     */
    public function classroomMatrix(Classroom $classroom, ReportTerm $term): array
    {
        $participants = RemedialParticipant::query()
            ->with([
                'student:id,nis,name',
                'program.teachingAssignment.subject:id,name',
                'program.teachingAssignment.classroom:id,name,grade',
                'program.assessmentScope:id,sequence,summary,kktp',
            ])
            ->where('status', '!=', RemedialParticipantStatus::Excluded->value)
            ->whereHas('program', static function ($q) use ($classroom, $term): void {
                $q->where('term', $term->value)
                    ->whereHas('teachingAssignment', static fn ($ta) => $ta->where('classroom_id', $classroom->id));
            })
            ->orderBy('student_id')
            ->orderBy('id')
            ->get();

        $unscored = 0;
        $rows = [];
        foreach ($participants as $p) {
            if ($p->status === RemedialParticipantStatus::Waiting) {
                $unscored++;
            }
            $prog = $p->program;
            $kktp = $this->remedial->resolveKktp($prog->teachingAssignment, $prog->component, $prog->assessmentScope);
            $rows[] = [
                'participant_id' => $p->id,
                'student_name' => $p->student->name,
                'nis' => $p->student->nis,
                'subject' => $prog->teachingAssignment->subject->name,
                'component_label' => $prog->assessmentScope !== null
                    ? "LM {$prog->assessmentScope->sequence}: {$prog->assessmentScope->summary}"
                    : $prog->component->label(),
                'method_label' => $prog->method->label(),
                'attempt' => $p->attempt,
                'original_score' => $p->original_score,
                'applied_score' => $p->applied_score,
                'kktp' => $kktp,
                'status' => $p->status->value,
                'status_label' => $p->status->label(),
                'scheduled_on' => $prog->scheduled_on?->toDateString(),
            ];
        }

        return [
            'unscored_count' => $unscored,
            'rows' => $rows,
        ];
    }

    /**
     * Rekap remedial per mapel × rombel untuk pemantau (`grades.monitor`), dibatasi unit.
     *
     * @return array{
     *   summary: array{programs: int, participants: int, scored: int, passed: int, not_passed: int},
     *   rows: list<array{
     *     unit: string,
     *     classroom: string,
     *     subject: string,
     *     teacher: string,
     *     programs: int,
     *     participants: int,
     *     scored: int,
     *     passed: int,
     *     not_passed: int
     *   }>
     * }
     */
    public function monitorRecap(?int $unitId, ReportTerm $term, ?int $academicYearId = null): array
    {
        /** @var Collection<int, RemedialProgram> $programs */
        $programs = RemedialProgram::query()
            ->with([
                'teachingAssignment.classroom.unit:id,code',
                'teachingAssignment.subject:id,name',
                'teachingAssignment.teacher:id,name',
                'assessmentScope:id,sequence,summary,kktp',
                'participants' => static fn ($q) => $q->where('status', '!=', RemedialParticipantStatus::Excluded->value),
            ])
            ->where('term', $term->value)
            ->whereHas('teachingAssignment', static function ($q) use ($unitId, $academicYearId): void {
                $q->when($academicYearId !== null, static fn ($yq) => $yq->where('academic_year_id', $academicYearId))
                    ->when($unitId !== null, static fn ($uq) => $uq->whereHas('classroom', static fn ($cq) => $cq->where('unit_id', $unitId)));
            })
            ->orderBy('teaching_assignment_id')
            ->orderBy('id')
            ->get();

        $grouped = [];
        $totals = ['programs' => 0, 'participants' => 0, 'scored' => 0, 'passed' => 0, 'not_passed' => 0];

        foreach ($programs as $prog) {
            $ta = $prog->teachingAssignment;
            $kktp = $this->remedial->resolveKktp($ta, $prog->component, $prog->assessmentScope);
            $key = (string) $ta->id;

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'unit' => $ta->classroom->unit->code,
                    'classroom' => $ta->classroom->name,
                    'subject' => $ta->subject->name,
                    'teacher' => $ta->teacher->name,
                    'programs' => 0,
                    'participants' => 0,
                    'scored' => 0,
                    'passed' => 0,
                    'not_passed' => 0,
                ];
            }

            $grouped[$key]['programs']++;
            $totals['programs']++;

            foreach ($prog->participants as $p) {
                $grouped[$key]['participants']++;
                $totals['participants']++;

                if ($p->status === RemedialParticipantStatus::Scored && $p->applied_score !== null && is_numeric($p->applied_score)) {
                    $grouped[$key]['scored']++;
                    $totals['scored']++;

                    if (bccomp($p->applied_score, (string) $kktp, 2) >= 0) {
                        $grouped[$key]['passed']++;
                        $totals['passed']++;
                    } else {
                        $grouped[$key]['not_passed']++;
                        $totals['not_passed']++;
                    }
                } else {
                    $grouped[$key]['not_passed']++;
                    $totals['not_passed']++;
                }
            }
        }

        return [
            'summary' => $totals,
            'rows' => array_values($grouped),
        ];
    }
}
