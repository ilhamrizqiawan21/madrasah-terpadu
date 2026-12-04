<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Domain\Grading\RemedialScoreCalculator;
use App\Enums\Permission;
use App\Enums\RemedialCapMode;
use App\Enums\RemedialComponent;
use App\Enums\RemedialMethod;
use App\Enums\RemedialParticipantStatus;
use App\Enums\RemedialProgramStatus;
use App\Enums\ReportTerm;
use App\Models\AssessmentScope;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\GradingConfig;
use App\Models\RemedialParticipant;
use App\Models\RemedialProgram;
use App\Models\ReportKktpDefault;
use App\Models\ReportLock;
use App\Models\SummativeScore;
use App\Models\TeachingAssignment;
use App\Models\TestScore;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\RemedialNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\GuardianNotifier;
use App\Support\AppTimezone;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penulis seluruh data remedial (ADR-051 / T-2101).
 * Nilai asli pada `summative_scores` dan `test_scores` tidak pernah ditimpa.
 */
final class RemedialService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly GuardianNotifier $notifier,
    ) {}

    /**
     * Membuat program remedial untuk satu komponen nilai dengan peserta otomatis < KKTP
     * (atau daftar siswa terpilih yang merupakan anggota rombel).
     *
     * @param  array{
     *   term: string,
     *   component: string,
     *   assessment_scope_id?: int|null,
     *   method: string,
     *   scheduled_on?: string|null,
     *   instructions?: string|null,
     *   student_ids?: list<int>|null
     * }  $data
     *
     * @throws AuthorizationException
     */
    public function createProgram(TeachingAssignment $assignment, array $data, User $actor): RemedialProgram
    {
        $assignment->loadMissing(['classroom.unit', 'subject']);
        $this->authorizeTeacher($assignment, $actor);

        $term = ReportTerm::from($data['term']);
        $component = RemedialComponent::from($data['component']);
        $method = RemedialMethod::from($data['method']);

        $this->assertUnlocked($assignment, $term);

        $scope = null;
        if ($component === RemedialComponent::Scope) {
            $scopeId = isset($data['assessment_scope_id']) ? (int) $data['assessment_scope_id'] : 0;
            $scope = AssessmentScope::query()
                ->where('teaching_assignment_id', $assignment->id)
                ->whereKey($scopeId)
                ->first();
            if ($scope === null) {
                throw ValidationException::withMessages(['assessment_scope_id' => 'Lingkup materi tidak ditemukan pada penugasan ini.']);
            }
        } elseif ($component === RemedialComponent::FinalTest && $term === ReportTerm::Mid) {
            throw ValidationException::withMessages(['component' => 'Tes SAS/SAT tidak berlaku untuk rapor STS.']);
        }

        $kktp = $this->resolveKktp($assignment, $component, $scope);
        $enrolledStudentIds = array_values(
            Enrollment::query()
                ->where('classroom_id', $assignment->classroom_id)
                ->where('academic_year_id', $assignment->academic_year_id)
                ->pluck('student_id')
                ->map(intval(...))
                ->all(),
        );

        $rawScores = $this->rawScoresForComponent($assignment, $component, $scope, $enrolledStudentIds);
        $priorParticipants = $this->priorParticipantsForComponent($assignment, $term, $component, $scope);

        $explicitIds = isset($data['student_ids'])
            ? array_values(array_unique(array_map(intval(...), $data['student_ids'])))
            : null;

        if ($explicitIds !== null) {
            $enrolledSet = array_flip($enrolledStudentIds);
            foreach ($explicitIds as $sid) {
                if (! isset($enrolledSet[$sid])) {
                    throw ValidationException::withMessages(['student_ids' => 'Terdapat siswa yang bukan anggota rombel ini.']);
                }
            }
            $candidateIds = $explicitIds;
        } else {
            $candidateIds = [];
            foreach ($enrolledStudentIds as $sid) {
                $decision = $priorParticipants->get($sid, collect())
                    ->where('status', '!=', RemedialParticipantStatus::Excluded)
                    ->sortByDesc('id')->first();
                if ($decision?->mastery_override === true) {
                    continue;
                }
                $raw = $rawScores[$sid] ?? null;
                $priorApplied = $priorParticipants->get($sid, collect())
                    ->where('status', RemedialParticipantStatus::Scored)
                    ->pluck('applied_score');
                $effective = RemedialScoreCalculator::highestEffective($raw, $priorApplied);
                if ($decision?->mastery_override === false || ($effective !== null && bccomp($effective, (string) $kktp, 2) < 0)) {
                    $candidateIds[] = $sid;
                }
            }
        }

        $participantRows = [];
        foreach ($candidateIds as $sid) {
            $attemptsUsed = $priorParticipants->get($sid, collect())
                ->where('status', '!=', RemedialParticipantStatus::Excluded)
                ->count();

            if ($attemptsUsed >= RemedialProgram::MAX_ATTEMPTS) {
                if ($explicitIds !== null) {
                    throw ValidationException::withMessages(['student_ids' => 'Siswa sudah mencapai batas maksimal 2 kali remedial pada komponen ini. Gunakan Catat bimbingan.']);
                }

                continue;
            }

            $participantRows[] = [
                'student_id' => $sid,
                'original_score' => $rawScores[$sid] ?? null,
                'attempt' => $attemptsUsed + 1,
            ];
        }

        if ($participantRows === []) {
            throw ValidationException::withMessages(['student_ids' => 'Tidak ada peserta yang memenuhi syarat remedial (semua sudah tuntas atau mencapai batas 2 percobaan).']);
        }

        return DB::transaction(function () use ($assignment, $term, $component, $scope, $method, $data, $participantRows, $actor): RemedialProgram {
            $program = RemedialProgram::query()->create([
                'teaching_assignment_id' => $assignment->id,
                'term' => $term,
                'component' => $component,
                'assessment_scope_id' => $scope?->id,
                'method' => $method,
                'scheduled_on' => isset($data['scheduled_on']) && $data['scheduled_on'] !== '' ? $data['scheduled_on'] : null,
                'instructions' => isset($data['instructions']) && trim((string) $data['instructions']) !== '' ? trim((string) $data['instructions']) : null,
                'status' => RemedialProgramStatus::Ongoing,
                'created_by' => $actor->id,
            ]);

            $createdParticipants = [];
            foreach ($participantRows as $row) {
                $createdParticipants[] = RemedialParticipant::query()->create([
                    'remedial_program_id' => $program->id,
                    'student_id' => $row['student_id'],
                    'original_score' => $row['original_score'],
                    'attempt' => $row['attempt'],
                    'status' => RemedialParticipantStatus::Waiting,
                ]);
            }

            $this->audit->record('remedial.program_created', $program, null, [
                'teaching_assignment_id' => $assignment->id,
                'term' => $term->value,
                'component' => $component->value,
                'assessment_scope_id' => $scope?->id,
                'method' => $method->value,
                'participants' => count($participantRows),
            ], $actor->id);

            $subjectName = $assignment->subject->name;
            $compLabel = $scope !== null ? "LM {$scope->sequence}: {$scope->summary}" : $component->label();
            $scheduleSuffix = $program->scheduled_on !== null ? ' pada '.$program->scheduled_on->format('d/m/Y') : '';
            $loaded = $program->load('participants.student');

            foreach ($loaded->participants as $part) {
                $studentName = $part->student->nickname ?? $part->student->name;
                $this->notifier->notifyStudentGuardians($part->student, new RemedialNotification(
                    titleText: "Jadwal Remedial · {$subjectName}",
                    bodyText: "{$studentName} dijadwalkan mengikuti remedial {$compLabel} ({$method->label()}){$scheduleSuffix}.",
                    targetUrl: route('guardian.home'),
                    tagKey: "remedial-scheduled-{$part->id}",
                ));
            }

            return $loaded;
        });
    }

    /**
     * Mengeluarkan peserta dari program remedial dengan alasan wajib.
     *
     * @throws AuthorizationException
     */
    public function excludeParticipant(RemedialParticipant $participant, string $reason, User $actor): RemedialParticipant
    {
        $participant->loadMissing('program.teachingAssignment.classroom');
        $program = $participant->program;
        $this->authorizeTeacher($program->teachingAssignment, $actor);
        $this->assertUnlocked($program->teachingAssignment, $program->term);

        $cleanReason = trim($reason);
        if ($cleanReason === '' || mb_strlen($cleanReason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Alasan mengeluarkan peserta wajib diisi (maks 500 karakter).']);
        }

        return DB::transaction(function () use ($participant, $program, $cleanReason, $actor): RemedialParticipant {
            /** @var RemedialParticipant $locked */
            $locked = RemedialParticipant::query()->whereKey($participant->id)->lockForUpdate()->firstOrFail();
            $before = ['status' => $locked->status->value, 'note' => $locked->note];

            $locked->forceFill([
                'status' => RemedialParticipantStatus::Excluded,
                'remedial_score' => null,
                'applied_score' => null,
                'note' => $cleanReason,
                'scored_by' => $actor->id,
                'scored_at' => CarbonImmutable::now(AppTimezone::name()),
            ])->save();

            $this->syncProgramStatus($program);
            $this->audit->record('remedial.participant_excluded', $locked, $before, [
                'status' => $locked->status->value,
                'note' => $cleanReason,
            ], $actor->id);

            return $locked;
        });
    }

    /**
     * Menyimpan nilai atau ketidakhadiran peserta dalam satu program remedial.
     *
     * @param  list<array{participant_id: int, status: string, remedial_score?: string|int|float|null, note?: string|null, mastery_override?: bool|null}>  $entries
     *
     * @throws AuthorizationException
     */
    public function scoreParticipants(RemedialProgram $program, array $entries, User $actor): RemedialProgram
    {
        $program->loadMissing(['teachingAssignment.classroom.unit', 'assessmentScope']);
        $assignment = $program->teachingAssignment;
        $this->authorizeTeacher($assignment, $actor);
        $this->assertUnlocked($assignment, $program->term);

        $kktp = $this->resolveKktp($assignment, $program->component, $program->assessmentScope);
        /** @var RemedialCapMode $capMode */
        $capMode = $assignment->classroom->unit->remedial_cap_mode ?? RemedialCapMode::Unlimited;

        return DB::transaction(function () use ($program, $entries, $kktp, $capMode, $actor): RemedialProgram {
            $now = CarbonImmutable::now(AppTimezone::name());
            $updatedCount = 0;
            $newlyScored = [];

            foreach ($entries as $idx => $entry) {
                /** @var RemedialParticipant|null $participant */
                $participant = RemedialParticipant::query()
                    ->with('student')
                    ->where('remedial_program_id', $program->id)
                    ->whereKey((int) $entry['participant_id'])
                    ->lockForUpdate()
                    ->first();

                if ($participant === null) {
                    throw ValidationException::withMessages(["entries.{$idx}.participant_id" => 'Peserta tidak termasuk dalam program remedial ini.']);
                }
                if ($participant->status === RemedialParticipantStatus::Excluded) {
                    continue;
                }

                if (array_key_exists('mastery_override', $entry)) {
                    $beforeMastery = $participant->mastery_override;
                    $participant->forceFill(['mastery_override' => $entry['mastery_override']])->save();
                    if ($beforeMastery !== $participant->mastery_override) {
                        $this->audit->record('remedial.mastery_decided', $participant,
                            ['mastery_override' => $beforeMastery],
                            ['mastery_override' => $participant->mastery_override], $actor->id);
                    }
                }
                $wasScored = $participant->status === RemedialParticipantStatus::Scored;
                $status = RemedialParticipantStatus::from($entry['status']);
                $note = isset($entry['note']) && trim((string) $entry['note']) !== '' ? trim((string) $entry['note']) : null;

                if ($status === RemedialParticipantStatus::Scored) {
                    $rawInput = $entry['remedial_score'] ?? null;
                    if ($rawInput === null || $rawInput === '' || ! is_numeric($rawInput)) {
                        throw ValidationException::withMessages(["entries.{$idx}.remedial_score" => 'Nilai remedial wajib diisi berupa angka 0–100.']);
                    }
                    $scoreStr = RemedialScoreCalculator::normalize((string) $rawInput);
                    if (bccomp($scoreStr, '0', 2) < 0 || bccomp($scoreStr, '100', 2) > 0) {
                        throw ValidationException::withMessages(["entries.{$idx}.remedial_score" => 'Nilai remedial harus di antara 0 sampai 100.']);
                    }

                    $applied = RemedialScoreCalculator::appliedScore($participant->original_score, $scoreStr, $kktp, $capMode);

                    $participant->forceFill([
                        'status' => RemedialParticipantStatus::Scored,
                        'remedial_score' => $scoreStr,
                        'applied_score' => $applied,
                        'note' => $note,
                        'scored_by' => $actor->id,
                        'scored_at' => $now,
                    ])->save();
                    $updatedCount++;

                    if (! $wasScored) {
                        $newlyScored[] = $participant;
                    }
                } elseif ($status === RemedialParticipantStatus::Absent) {
                    $participant->forceFill([
                        'status' => RemedialParticipantStatus::Absent,
                        'remedial_score' => null,
                        'applied_score' => null,
                        'note' => $note,
                        'scored_by' => $actor->id,
                        'scored_at' => $now,
                    ])->save();
                    $updatedCount++;
                } elseif ($status === RemedialParticipantStatus::Waiting) {
                    $participant->forceFill([
                        'status' => RemedialParticipantStatus::Waiting,
                        'remedial_score' => null,
                        'applied_score' => null,
                        'note' => $note,
                        'scored_by' => null,
                        'scored_at' => null,
                    ])->save();
                    $updatedCount++;
                }
            }

            $this->syncProgramStatus($program);

            $this->audit->record('remedial.scores_saved', $program, null, [
                'updated' => $updatedCount,
                'cap_mode' => $capMode->value,
                'kktp' => $kktp,
                'status' => $program->status->value,
            ], $actor->id);

            $subjectName = $program->teachingAssignment->subject->name;
            $compLabel = $program->assessmentScope !== null
                ? "LM {$program->assessmentScope->sequence}: {$program->assessmentScope->summary}"
                : $program->component->label();

            foreach ($newlyScored as $part) {
                $studentName = $part->student->nickname ?? $part->student->name;
                $this->notifier->notifyStudentGuardians($part->student, new RemedialNotification(
                    titleText: "Hasil Remedial · {$subjectName}",
                    bodyText: "Remedial {$compLabel} untuk {$studentName} telah dinilai (nilai dipakai: {$part->applied_score}).",
                    targetUrl: route('guardian.home'),
                    tagKey: "remedial-scored-{$part->id}",
                ));
            }

            return $program->fresh(['participants.student']) ?? $program;
        });
    }

    /**
     * Mencatat bimbingan tindak lanjut setelah percobaan ke-2 tanpa mengubah nilai.
     *
     * @throws AuthorizationException
     */
    public function recordGuidance(RemedialParticipant $participant, string $note, User $actor): RemedialParticipant
    {
        $participant->loadMissing('program.teachingAssignment.classroom');
        $program = $participant->program;
        $this->authorizeTeacher($program->teachingAssignment, $actor);
        $this->assertUnlocked($program->teachingAssignment, $program->term);

        $clean = trim($note);
        if ($clean === '' || mb_strlen($clean) > 1000) {
            throw ValidationException::withMessages(['guidance_note' => 'Catatan bimbingan wajib diisi (maks 1000 karakter).']);
        }

        return DB::transaction(function () use ($participant, $clean, $actor): RemedialParticipant {
            /** @var RemedialParticipant $locked */
            $locked = RemedialParticipant::query()->whereKey($participant->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill(['guidance_note' => $clean])->save();

            $this->audit->record('remedial.guidance_recorded', $locked, null, [
                'guidance_note' => $clean,
            ], $actor->id);

            return $locked;
        });
    }

    /**
     * Pengaturan batas atas nilai remedial per unit (`tanpa_batas` bawaan | `kktp`).
     *
     * @throws AuthorizationException
     */
    public function updateUnitCapMode(Unit $unit, RemedialCapMode $mode, User $actor): Unit
    {
        if (! $actor->can(Permission::GradesManage->value) || ! UnitScope::allows($actor, $unit->id)) {
            throw new AuthorizationException('Anda tidak berhak mengubah aturan batas nilai remedial unit ini.');
        }

        return DB::transaction(function () use ($unit, $mode, $actor): Unit {
            /** @var Unit $locked */
            $locked = Unit::query()->whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $before = ['remedial_cap_mode' => $locked->remedial_cap_mode->value];

            $locked->forceFill(['remedial_cap_mode' => $mode])->save();
            $this->audit->record('remedial.cap_mode_updated', $locked, $before, [
                'remedial_cap_mode' => $mode->value,
            ], $actor->id);

            return $locked;
        });
    }

    public function resolveKktp(TeachingAssignment $assignment, RemedialComponent $component, ?AssessmentScope $scope): int
    {
        if ($component === RemedialComponent::Scope && $scope !== null) {
            return (int) $scope->kktp;
        }

        $config = GradingConfig::query()->where('teaching_assignment_id', $assignment->id)->first();
        if ($config !== null) {
            return (int) $config->kktp;
        }

        $assignment->loadMissing('classroom');
        $default = ReportKktpDefault::query()
            ->where('subject_id', $assignment->subject_id)
            ->where('grade', (string) $assignment->classroom->grade)
            ->value('kktp');

        return $default !== null ? (int) $default : GradingConfig::DEFAULTS['kktp'];
    }

    /**
     * @throws AuthorizationException
     */
    private function authorizeTeacher(TeachingAssignment $assignment, User $actor): void
    {
        $isOwner = $assignment->user_id === $actor->id && $actor->can(Permission::GradesInput->value);
        $isManager = $actor->can(Permission::GradesManage->value) && UnitScope::allows($actor, $assignment->classroom->unit_id);

        if (! $isOwner && ! $isManager) {
            throw new AuthorizationException('Anda tidak berhak mengelola remedial pada penugasan ini.');
        }
    }

    private function assertUnlocked(TeachingAssignment $assignment, ReportTerm $term): void
    {
        $submitted = GradeSubmission::query()
            ->where('teaching_assignment_id', $assignment->id)
            ->where('term', $term->value)
            ->exists();

        if ($submitted) {
            throw ValidationException::withMessages(['term' => 'Nilai komponen ini sudah dikirim. Buka kiriman terlebih dahulu sebelum mengubah remedial.']);
        }

        $locked = ReportLock::query()
            ->where('classroom_id', $assignment->classroom_id)
            ->where('term', $term->value)
            ->exists();

        if ($locked) {
            throw ValidationException::withMessages(['term' => 'Rapor rombel ini sudah dikunci.']);
        }
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, string|null>
     */
    private function rawScoresForComponent(
        TeachingAssignment $assignment,
        RemedialComponent $component,
        ?AssessmentScope $scope,
        array $studentIds,
    ): array {
        if ($studentIds === []) {
            return [];
        }

        if ($component === RemedialComponent::Scope && $scope !== null) {
            return SummativeScore::query()
                ->where('assessment_scope_id', $scope->id)
                ->whereIn('student_id', $studentIds)
                ->pluck('score', 'student_id')
                ->all();
        }

        $testTerm = $component === RemedialComponent::MidTest ? ReportTerm::Mid : ReportTerm::Final;

        return TestScore::query()
            ->where('teaching_assignment_id', $assignment->id)
            ->where('term', $testTerm->value)
            ->whereIn('student_id', $studentIds)
            ->pluck('score', 'student_id')
            ->all();
    }

    /**
     * @return Collection<int, \Illuminate\Database\Eloquent\Collection<int, RemedialParticipant>>
     */
    private function priorParticipantsForComponent(
        TeachingAssignment $assignment,
        ReportTerm $term,
        RemedialComponent $component,
        ?AssessmentScope $scope,
    ): Collection {
        return RemedialParticipant::query()
            ->whereHas('program', function ($q) use ($assignment, $term, $component, $scope): void {
                $q->where('teaching_assignment_id', $assignment->id)
                    ->where('term', $term->value)
                    ->where('component', $component->value)
                    ->when($scope !== null, static fn ($sq) => $sq->where('assessment_scope_id', $scope->id));
            })
            ->get()
            ->groupBy('student_id');
    }

    private function syncProgramStatus(RemedialProgram $program): void
    {
        $active = RemedialParticipant::query()
            ->where('remedial_program_id', $program->id)
            ->where('status', '!=', RemedialParticipantStatus::Excluded->value)
            ->get(['status']);

        $allDone = $active->isNotEmpty() && $active->every(
            static fn (RemedialParticipant $p): bool => in_array($p->status, [RemedialParticipantStatus::Scored, RemedialParticipantStatus::Absent], true),
        );

        $program->forceFill([
            'status' => $allDone ? RemedialProgramStatus::Completed : RemedialProgramStatus::Ongoing,
        ])->save();
    }
}
