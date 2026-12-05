<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Domain\Attendance\AttendanceClassifier;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AttendanceDay;
use App\Models\Student;
use App\Models\User;
use App\Services\Attendance\SchoolCalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Presensi siswa resmi baca-saja dan dibatasi pada akun yang masuk. */
class AttendanceController extends Controller
{
    public function __construct(private readonly SchoolCalendarService $calendar) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = Student::query()->with('unit')->where('user_id', $user->id)->firstOrFail();
        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $classroom = $activeYearId === null ? null : $student->enrollments()
            ->where('academic_year_id', $activeYearId)
            ->with('classroom:id,name')
            ->first()?->classroom;
        $now = CarbonImmutable::now(AttendanceClassifier::BUSINESS_TIMEZONE);
        $today = AttendanceDay::query()
            ->where('student_id', $student->id)
            ->whereDate('school_date', $now->toDateString())
            ->first();

        return Inertia::render('student/attendance', [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'unit' => $student->unit->name,
                'classroom' => $classroom?->name,
            ],
            'today' => [
                'date' => $now->toDateString(),
                'is_holiday' => $this->calendar->isHoliday($student->unit, $now->toDateString()),
                'status' => $today?->status->value,
                'status_label' => $today?->status->label() ?? 'Belum tercatat',
                'checked_in_at' => $today?->checked_in_at?->setTimezone(AttendanceClassifier::BUSINESS_TIMEZONE)->format('H.i'),
                'checked_out_at' => $today?->checked_out_at?->setTimezone(AttendanceClassifier::BUSINESS_TIMEZONE)->format('H.i'),
            ],
        ]);
    }
}
