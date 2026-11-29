<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\LessonSchedule;
use App\Models\Student;
use Inertia\Inertia;
use Inertia\Response;

/** Jadwal pelajaran mingguan kelas anak (portal wali). */
class ScheduleController extends Controller
{
    private const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    public function __invoke(Student $student): Response
    {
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

        return Inertia::render('guardian/schedule', [
            'student' => ['id' => $student->id, 'name' => $student->name],
            'classroom' => $enrollment?->classroom->name,
            'today' => now('Asia/Makassar')->dayOfWeekIso,
            'days' => $days,
        ]);
    }
}
