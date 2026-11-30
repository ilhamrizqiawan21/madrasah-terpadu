<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAttendance;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->teacher = User::factory()->create(['is_active' => true]);
    $this->teacher->assignRole(RoleEnum::Teacher->value);
});

test('peran tanpa izin presensi ditolak 403 di absensi per mapel', function (): void {
    $treasurer = User::factory()->create(['is_active' => true]);
    $treasurer->assignRole(RoleEnum::Treasurer->value);

    $this->actingAs($treasurer)
        ->get(route('admin.subject-attendance.index'))
        ->assertForbidden();
});

test('guru dapat menyimpan dan memperbarui absensi per mapel dan menolak siswa luar rombel', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI', 'is_active' => true]);
    $year = AcademicYear::factory()->create(['is_active' => true]);
    $classroom = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'is_active' => true, 'homeroom_teacher_id' => $this->teacher->id]);
    $subject = Subject::query()->create(['unit_id' => $unit->id, 'code' => 'IPA', 'name' => 'IPA', 'is_active' => true]);

    $student = Student::factory()->for($unit)->create(['status' => StudentStatus::Active]);
    $outsider = Student::factory()->for($unit)->create(['status' => StudentStatus::Active]);

    Enrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
    ]);

    // Siswa bukan anggota rombel ditolak
    $this->actingAs($this->teacher)
        ->post(route('admin.subject-attendance.store'), [
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'attendance_date' => '2026-11-28',
            'entries' => [
                ['student_id' => $outsider->id, 'status' => AttendanceStatus::Present->value, 'notes' => null],
            ],
        ])
        ->assertSessionHasErrors('entries');

    // Simpan kehadiran siswa rombel
    $this->actingAs($this->teacher)
        ->post(route('admin.subject-attendance.store'), [
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'attendance_date' => '2026-11-28',
            'entries' => [
                ['student_id' => $student->id, 'status' => AttendanceStatus::Late->value, 'notes' => 'Terlambat masuk lab'],
            ],
        ])
        ->assertRedirect();

    expect(SubjectAttendance::query()->count())->toBe(1)
        ->and(SubjectAttendance::query()->first()?->status)->toBe(AttendanceStatus::Late);

    // Upsert idempoten pada tanggal & mapel yang sama
    $this->actingAs($this->teacher)
        ->post(route('admin.subject-attendance.store'), [
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'attendance_date' => '2026-11-28',
            'entries' => [
                ['student_id' => $student->id, 'status' => AttendanceStatus::Present->value, 'notes' => null],
            ],
        ])
        ->assertRedirect();

    expect(SubjectAttendance::query()->count())->toBe(1)
        ->and(SubjectAttendance::query()->first()?->status)->toBe(AttendanceStatus::Present);

    $this->actingAs($this->teacher)
        ->get(route('admin.subject-attendance.index', [
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'date' => '2026-11-28',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/attendance/subject')
            ->where('rows.0.student_id', $student->id)
            ->where('rows.0.recorded', true)
        );
});
