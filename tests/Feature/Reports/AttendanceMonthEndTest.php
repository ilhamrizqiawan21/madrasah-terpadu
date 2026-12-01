<?php

declare(strict_types=1);

use App\Enums\AttendanceDecider;
use App\Enums\AttendanceStatus;
use App\Models\AcademicYear;
use App\Models\AttendanceDay;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Unit;
use App\Services\Reports\AttendanceReportService;

test('rekap absensi bulanan ikut menghitung hari terakhir bulan', function (): void {
    $unit = Unit::factory()->create();
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create();
    $student = Student::factory()->for($unit)->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    foreach (['2026-11-02', '2026-11-30'] as $date) {
        AttendanceDay::query()->create(['student_id' => $student->id, 'school_date' => $date, 'status' => AttendanceStatus::Sick, 'decided_by' => AttendanceDecider::Manual]);
    }

    $service = app(AttendanceReportService::class);
    expect($service->build('monthly', $unit->id, null, '2026-11-30', '2026-11')['summary']['sick'])->toBe(2)
        ->and($service->build('student', $unit->id, null, '2026-11-30', '2026-11')['summary']['sick'])->toBe(2);
});
