<?php

declare(strict_types=1);

namespace App\Services\Elearning;

use App\Enums\Feature;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Enrollment;
use App\Models\PointRule;
use App\Models\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Behavior\BehaviorRecordService;
use App\Services\Features\FeatureFlags;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pengumpulan jawaban Tugas & PR (oleh wali di portal) dan penilaian guru 0–100.
 */
final class AssignmentSubmissionService
{
    public const LATE_RULE_CODE = 'TGS-TELAT';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly BehaviorRecordService $behavior,
        private readonly FeatureFlags $features,
    ) {}

    public function isEnrolled(Assignment $assignment, Student $student): bool
    {
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');

        return $yearId !== null && Enrollment::query()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $yearId)
            ->where('classroom_id', $assignment->classroom_id)
            ->exists();
    }

    public function submit(Assignment $assignment, Student $student, ?UploadedFile $file, ?string $note, User $actor): AssignmentSubmission
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        if (! $this->isEnrolled($assignment, $student)) {
            throw ValidationException::withMessages(['file' => 'Siswa tidak terdaftar di rombel tugas ini.']);
        }

        return DB::transaction(function () use ($assignment, $student, $file, $note, $actor): AssignmentSubmission {
            $submission = AssignmentSubmission::query()
                ->where('assignment_id', $assignment->id)
                ->where('student_id', $student->id)
                ->lockForUpdate()
                ->first();

            if ($submission?->score !== null) {
                throw ValidationException::withMessages(['file' => 'Tugas ini sudah dinilai guru, jawaban tidak bisa diganti.']);
            }
            if ($file === null && $note === null && $submission?->file_path === null) {
                throw ValidationException::withMessages(['file' => 'Unggah berkas jawaban atau tulis jawaban singkat.']);
            }

            $oldPath = $submission?->file_path;
            $path = $oldPath;
            $name = $submission?->file_name;
            if ($file !== null) {
                $stored = Storage::disk('local')->putFile('assignment-submissions', $file);
                $path = $stored !== false ? $stored : $oldPath;
                $name = mb_substr($file->getClientOriginalName(), 0, 180);
            }

            $submission ??= new AssignmentSubmission(['assignment_id' => $assignment->id, 'student_id' => $student->id]);
            $submission->forceFill([
                'file_path' => $path,
                'file_name' => $name,
                'note' => $note,
                'submitted_at' => CarbonImmutable::now(),
                'submitted_by' => $actor->id,
            ])->save();

            if ($file !== null && $oldPath !== null && $oldPath !== $path) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($oldPath));
            }

            $this->audit->record('assignment.submitted', $submission, null, ['assignment_id' => $assignment->id, 'student_id' => $student->id], $actor->id);

            $this->penalizeIfLate($assignment, $student, $submission);

            return $submission;
        });
    }

    /**
     * Kiriman lewat tenggat memotong poin sekali per tugas, bertingkat: ≤1 hari TGS-TELAT, 2–3 hari TGS-TELAT-2, >3 hari TGS-TELAT-3.
     * Mengganti jawaban tidak memotong lagi. Dicatat atas nama guru pemberi tugas.
     */
    private function penalizeIfLate(Assignment $assignment, Student $student, AssignmentSubmission $submission): void
    {
        if ($submission->late_behavior_record_id !== null
            || $submission->submitted_at === null
            || $submission->submitted_at->lte($assignment->due_at)
            || ! $this->features->enabled(Feature::Behavior)) {
            return;
        }

        $hoursLate = $assignment->due_at->diffInHours($submission->submitted_at);
        $code = match (true) {
            $hoursLate <= 24 => self::LATE_RULE_CODE,
            $hoursLate <= 72 => self::LATE_RULE_CODE.'-2',
            default => self::LATE_RULE_CODE.'-3',
        };

        $rule = PointRule::query()
            ->where('code', $code)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', $student->unit_id))
            ->orderByRaw('unit_id is null')
            ->first();

        if ($rule === null) {
            return;
        }

        $assignment->loadMissing('teacher', 'subject');
        $record = $this->behavior->recordMany(
            actor: $assignment->teacher,
            studentIds: [$student->id],
            rule: $rule,
            occurredOn: $submission->submitted_at->setTimezone(AppTimezone::name())->toDateString(),
            note: 'Tugas "'.$assignment->title.'" ('.$assignment->subject->name.') dikumpulkan terlambat '.$this->lateLabel($hoursLate).'.',
        )->first();

        if ($record !== null) {
            $submission->forceFill(['late_behavior_record_id' => $record->id])->save();
        }
    }

    private function lateLabel(float $hours): string
    {
        return $hours < 24 ? max(1, (int) ceil($hours)).' jam' : (int) ceil($hours / 24).' hari';
    }

    /**
     * Guru boleh menilai siswa yang belum mengumpulkan lewat portal (mis. jawaban di kertas).
     */
    public function grade(Assignment $assignment, Student $student, int $score, ?string $feedback, User $actor): AssignmentSubmission
    {
        if (! $this->isEnrolled($assignment, $student)) {
            throw ValidationException::withMessages(['score' => 'Siswa tidak terdaftar di rombel tugas ini.']);
        }

        return DB::transaction(function () use ($assignment, $student, $score, $feedback, $actor): AssignmentSubmission {
            $submission = AssignmentSubmission::query()->firstOrNew(['assignment_id' => $assignment->id, 'student_id' => $student->id]);
            $before = $submission->exists ? ['score' => $submission->score, 'feedback' => $submission->feedback] : null;

            $submission->forceFill([
                'score' => $score,
                'feedback' => $feedback !== null && trim($feedback) !== '' ? trim($feedback) : null,
                'graded_at' => CarbonImmutable::now(),
                'graded_by' => $actor->id,
            ])->save();

            $this->audit->record('assignment.graded', $submission, $before, ['score' => $score, 'feedback' => $submission->feedback], $actor->id);

            return $submission;
        });
    }

    /**
     * Daftar siswa rombel beserta status pengumpulan dan nilainya.
     *
     * @return list<array{student_id: int, nis: string, name: string, submitted_at: ?string, late: bool, has_file: bool, is_image: bool, file_name: ?string, note: ?string, score: ?int, feedback: ?string}>
     */
    public function roster(Assignment $assignment): array
    {
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');
        if ($yearId === null) {
            return [];
        }

        $submissions = AssignmentSubmission::query()->where('assignment_id', $assignment->id)->get()->keyBy('student_id');

        return array_values(Enrollment::query()->activeStudents()
            ->with('student:id,nis,name')
            ->where('classroom_id', $assignment->classroom_id)
            ->where('academic_year_id', $yearId)
            ->get()
            ->sortBy(fn (Enrollment $e): string => $e->student->name)
            ->map(function (Enrollment $e) use ($submissions, $assignment): array {
                /** @var AssignmentSubmission|null $s */
                $s = $submissions->get($e->student_id);

                return [
                    'student_id' => $e->student_id,
                    'nis' => $e->student->nis,
                    'name' => $e->student->name,
                    'submitted_at' => $s?->submitted_at?->setTimezone(AppTimezone::name())->toIso8601String(),
                    'late' => $s?->submitted_at !== null && $s->submitted_at->greaterThan($assignment->due_at),
                    'has_file' => $s?->file_path !== null,
                    'is_image' => self::isImagePath($s !== null ? ($s->file_name ?? $s->file_path) : null),
                    'file_name' => $s?->file_name,
                    'note' => $s?->note,
                    'score' => $s?->score,
                    'feedback' => $s?->feedback,
                ];
            })
            ->all());
    }

    public static function isImagePath(?string $path): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true);
    }
}
