<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\LessonSchedule;
use App\Models\Student;
use App\Models\User;
use App\Support\AppTimezone;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Jadwal pelajaran mingguan siswa resmi, baca-saja dan terbatas pada rombelnya. */
class ScheduleController extends Controller
{
    private const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = Student::query()->with('unit')->where('user_id', $user->id)->firstOrFail();
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');
        $enrollment = $yearId === null ? null : $student->enrollments()
            ->where('academic_year_id', $yearId)
            ->with('classroom:id,name')
            ->first();

        $items = $enrollment === null ? collect() : LessonSchedule::query()
            ->with(['period', 'subject:id,name', 'teacher:id,name', 'room:id,name'])
            ->where('classroom_id', $enrollment->classroom_id)
            ->get()
            ->sortBy(fn (LessonSchedule $item): int => $item->period->sort_order);

        $days = [];
        foreach (self::DAYS as $weekday => $label) {
            $lessons = $items->where('weekday', $weekday)->values()->map(fn (LessonSchedule $item): array => [
                'id' => $item->id,
                'period' => $item->period->name,
                'starts_at' => substr($item->period->starts_at, 0, 5),
                'ends_at' => substr($item->period->ends_at, 0, 5),
                'subject' => $item->subject->name,
                'teacher' => $item->teacher->name,
                'room' => $item->room?->name,
            ])->all();

            if ($lessons !== [] || $weekday <= 5) {
                $days[] = ['weekday' => $weekday, 'label' => $label, 'lessons' => $lessons];
            }
        }

        return Inertia::render('student/schedule', [
            'student' => $this->studentPayload($student, $enrollment?->classroom->name),
            'classroom' => $enrollment?->classroom->name,
            'today' => now(AppTimezone::name())->dayOfWeekIso,
            'days' => $days,
        ]);
    }

    /** @return array{id: int, name: string, nis: string, nisn: string|null, unit: string, classroom: string|null} */
    private function studentPayload(Student $student, ?string $classroom): array
    {
        return [
            'id' => $student->id,
            'name' => $student->name,
            'nis' => $student->nis,
            'nisn' => $student->nisn,
            'unit' => $student->unit->name,
            'classroom' => $classroom,
        ];
    }
}
