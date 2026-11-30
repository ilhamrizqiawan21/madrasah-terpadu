<?php

declare(strict_types=1);

use App\Enums\AttendanceDecider;
use App\Enums\AttendanceStatus;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AttendanceDay;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\ReportHomeroomRecord;
use App\Models\ReportLock;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-10-01 10:00', 'Asia/Makassar'));
});

/**
 * @return array{classroom: Classroom, homeroom: User, admin: User, assignments: list<TeachingAssignment>, student: Student}
 */
function classSetup(): array
{
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create(['starts_on' => '2026-07-13', 'ends_on' => '2026-12-19']);
    $homeroom = User::factory()->create();
    $homeroom->assignRole(RoleEnum::Teacher->value);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '3-A', 'homeroom_teacher_id' => $homeroom->id]);

    $assignments = [];
    foreach (['Fikih', 'Matematika'] as $name) {
        $assignments[] = TeachingAssignment::factory()->create([
            'subject_id' => Subject::factory()->create(['unit_id' => $unit->id, 'name' => $name])->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
        ]);
    }

    $student = Student::factory()->for($unit)->create(['name' => 'Salma', 'status' => StudentStatus::Active]);
    Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);

    return compact('classroom', 'homeroom', 'admin', 'assignments', 'student');
}

test('ketidakhadiran terisi otomatis dari presensi harian semester berjalan sampai disimpan wali kelas', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'student' => $student] = classSetup();
    foreach ([['2026-08-03', AttendanceStatus::Sick], ['2026-08-04', AttendanceStatus::Sick], ['2026-08-05', AttendanceStatus::Excused], ['2026-09-01', AttendanceStatus::Absent], ['2026-09-02', AttendanceStatus::Present], ['2026-06-01', AttendanceStatus::Absent]] as [$date, $status]) {
        AttendanceDay::query()->create(['student_id' => $student->id, 'school_date' => $date, 'status' => $status, 'decided_by' => AttendanceDecider::cases()[0]]);
    }

    $this->actingAs($homeroom)->get(route('admin.report-classes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/report-grades/homeroom')
            ->where('rows.0.sick', 2)
            ->where('rows.0.permit', 1)
            ->where('rows.0.absent', 1)
            ->where('rows.0.saved', false)
            ->has('subjects', 2));

    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid',
        'entries' => [['student_id' => $student->id, 'sick' => 3, 'permit' => 1, 'absent' => 0, 'note' => 'Tingkatkan semangat membaca.']],
    ])->assertSessionHasNoErrors();

    $record = ReportHomeroomRecord::query()->firstOrFail();
    expect($record->sick)->toBe(3)
        ->and($record->note)->toBe('Tingkatkan semangat membaca.')
        ->and(AuditLog::query()->where('action', 'report_homeroom.saved')->exists())->toBeTrue();
});

test('bukan wali kelas rombel itu ditolak dan tidak melihat rombel', function (): void {
    ['classroom' => $classroom, 'student' => $student] = classSetup();
    $other = User::factory()->create();
    $other->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($other)->get(route('admin.report-classes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('classrooms', 0));
    $this->actingAs($other)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => $student->id, 'sick' => 0, 'permit' => 0, 'absent' => 0]],
    ])->assertForbidden();
    $this->actingAs($other)->post(route('admin.report-classes.lock', $classroom), ['term' => 'mid'])->assertForbidden();
});

test('kunci ditolak bila ada mapel belum terkirim, lalu kunci menolak ubah nilai dan catatan sampai admin membukanya', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'admin' => $admin, 'assignments' => [$fikih, $mtk], 'student' => $student] = classSetup();
    GradeSubmission::query()->create(['teaching_assignment_id' => $fikih->id, 'term' => 'mid', 'submitted_by' => $admin->id, 'submitted_at' => now()]);

    $this->actingAs($homeroom)->post(route('admin.report-classes.lock', $classroom), ['term' => 'mid'])
        ->assertSessionHasErrors(['lock' => 'Belum semua mapel mengirim nilai: Matematika.']);

    GradeSubmission::query()->create(['teaching_assignment_id' => $mtk->id, 'term' => 'mid', 'submitted_by' => $admin->id, 'submitted_at' => now()]);
    $this->actingAs($homeroom)->post(route('admin.report-classes.lock', $classroom), ['term' => 'mid'])->assertSessionHasNoErrors();
    expect(ReportLock::query()->count())->toBe(1);

    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => $student->id, 'sick' => 1, 'permit' => 0, 'absent' => 0]],
    ])->assertSessionHasErrors('lock');
    $this->actingAs($homeroom)->delete(route('admin.report-classes.unlock', $classroom), ['term' => 'mid'])->assertForbidden();

    // Rapor akhir semester tidak ikut terkunci oleh kunci STS.
    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'final', 'entries' => [['student_id' => $student->id, 'sick' => 1, 'permit' => 0, 'absent' => 0]],
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->delete(route('admin.report-classes.unlock', $classroom), ['term' => 'mid'])->assertSessionHasNoErrors();
    expect(ReportLock::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'report.unlocked')->exists())->toBeTrue();
});

test('jumlah ketidakhadiran negatif dan siswa di luar rombel ditolak', function (): void {
    ['classroom' => $classroom, 'homeroom' => $homeroom, 'student' => $student] = classSetup();

    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => $student->id, 'sick' => -1, 'permit' => 0, 'absent' => 0]],
    ])->assertSessionHasErrors('entries.0.sick');
    $this->actingAs($homeroom)->put(route('admin.report-classes.records.update', $classroom), [
        'term' => 'mid', 'entries' => [['student_id' => Student::factory()->create()->id, 'sick' => 0, 'permit' => 0, 'absent' => 0]],
    ])->assertSessionHasErrors('entries');
});
