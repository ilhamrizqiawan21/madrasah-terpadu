<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\LessonPeriod;
use App\Models\Subject;
use App\Models\SubjectAttendance;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan kehadiran siswa per mata pelajaran (Absensi > Absensi per Mapel).
 */
final class SubjectAttendanceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<array{student_id: int, status: string, notes: ?string}>  $entries
     */
    public function recordBatch(
        Classroom $classroom,
        Subject $subject,
        ?int $lessonPeriodId,
        string $attendanceDate,
        array $entries,
        User $actor,
    ): int {
        if ($subject->unit_id !== $classroom->unit_id) {
            throw ValidationException::withMessages([
                'subject_id' => 'Mata pelajaran harus berasal dari unit yang sama dengan rombel.',
            ]);
        }

        if ($lessonPeriodId !== null) {
            $validPeriod = LessonPeriod::query()
                ->where('id', $lessonPeriodId)
                ->where('unit_id', $classroom->unit_id)
                ->exists();

            if (! $validPeriod) {
                throw ValidationException::withMessages([
                    'lesson_period_id' => 'Jam pelajaran tidak sesuai dengan unit rombel.',
                ]);
            }
        }

        $enrolledIds = Enrollment::query()
            ->where('classroom_id', $classroom->id)
            ->pluck('student_id')
            ->flip();

        foreach ($entries as $entry) {
            if (! $enrolledIds->has($entry['student_id'])) {
                throw ValidationException::withMessages([
                    'entries' => 'Terdapat siswa yang bukan anggota rombel ini.',
                ]);
            }
        }

        return DB::transaction(function () use ($classroom, $subject, $lessonPeriodId, $attendanceDate, $entries, $actor): int {
            $existing = SubjectAttendance::query()
                ->where('classroom_id', $classroom->id)
                ->where('subject_id', $subject->id)
                ->whereDate('attendance_date', $attendanceDate)
                ->get()
                ->keyBy('student_id');

            $count = 0;

            foreach ($entries as $entry) {
                /** @var SubjectAttendance|null $record */
                $record = $existing->get($entry['student_id']);

                if ($record !== null) {
                    $record->forceFill([
                        'lesson_period_id' => $lessonPeriodId,
                        'status' => $entry['status'],
                        'notes' => $entry['notes'],
                        'recorded_by' => $actor->id,
                    ])->save();
                } else {
                    SubjectAttendance::query()->create([
                        'classroom_id' => $classroom->id,
                        'subject_id' => $subject->id,
                        'student_id' => $entry['student_id'],
                        'attendance_date' => $attendanceDate,
                        'lesson_period_id' => $lessonPeriodId,
                        'status' => $entry['status'],
                        'notes' => $entry['notes'],
                        'recorded_by' => $actor->id,
                    ]);
                }

                $count++;
            }

            $this->audit->record(
                'subject_attendance.recorded',
                $classroom,
                null,
                [
                    'classroom_id' => $classroom->id,
                    'subject_id' => $subject->id,
                    'lesson_period_id' => $lessonPeriodId,
                    'attendance_date' => $attendanceDate,
                    'count' => $count,
                ],
                $actor->id,
            );

            return $count;
        });
    }
}
