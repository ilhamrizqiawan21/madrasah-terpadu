<?php

declare(strict_types=1);

use App\Enums\LessonPeriodKind;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Classroom;
use App\Models\CounselingSession;
use App\Models\Enrollment;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\TeachingSession;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dashboard\StaffDashboardService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('beranda guru memuat jadwal hari ini, tugas perlu dinilai, dan kemajuan nilai rapor; admin tidak mendapat bagian guru', function (): void {
    $today = now('Asia/Makassar');
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create(['starts_on' => $today->copy()->subDays(20)->toDateString(), 'ends_on' => $today->copy()->addDays(120)->toDateString()]);
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '5-A', 'grade' => '5']);
    $subject = Subject::factory()->create(['unit_id' => $unit->id, 'name' => 'IPAS']);
    $teaching = TeachingAssignment::factory()->create(['user_id' => $teacher->id, 'subject_id' => $subject->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);

    $period = LessonPeriod::query()->create(['unit_id' => $unit->id, 'weekday' => null, 'name' => 'JP 1', 'starts_at' => '00:00', 'ends_at' => '23:59', 'kind' => LessonPeriodKind::Lesson, 'sort_order' => 1, 'is_break' => false]);
    LessonSchedule::query()->create(['classroom_id' => $classroom->id, 'weekday' => $today->dayOfWeekIso, 'lesson_period_id' => $period->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id]);

    $students = [];
    foreach (['Siswa Satu', 'Siswa Dua'] as $name) {
        $student = Student::factory()->for($unit)->create(['name' => $name, 'status' => StudentStatus::Active]);
        Enrollment::factory()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
        $students[] = $student;
    }
    $task = Assignment::query()->create(['subject_id' => $subject->id, 'classroom_id' => $classroom->id, 'teacher_id' => $teacher->id, 'title' => 'PR Ekosistem', 'due_at' => now()->addDay()]);
    foreach ($students as $student) {
        AssignmentSubmission::query()->forceCreate(['assignment_id' => $task->id, 'student_id' => $student->id, 'note' => 'sudah', 'submitted_at' => now()]);
    }
    AssignmentSubmission::query()->where('student_id', $students[0]->id)->update(['score' => 90]);

    $this->actingAs($teacher)->get(route('admin.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/dashboard')
        ->has('teacher.today.items', 1)
        ->where('teacher.today.items.0.subject', 'IPAS')
        ->where('teacher.today.items.0.classroom', '5-A')
        ->where('teacher.today.items.0.state', 'now')
        ->where('teacher.to_grade.total', 1)
        ->where('teacher.to_grade.items.0.title', 'PR Ekosistem')
        ->where('teacher.report.code', 'STS')
        ->where('teacher.report.assignments', 1)
        ->where('teacher.report.submitted', 0)
        ->where('teacher.report.items.0.id', $teaching->id)
        ->where('teacher.report.items.0.missing', 2));

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('teacher', null));
});

test('JP yang diserahkan ke pengganti tidak tampil untuk guru asal, dan tampil sebagai pengganti untuk guru pengganti', function (): void {
    $today = now('Asia/Makassar');
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create(['starts_on' => $today->copy()->subDays(20)->toDateString(), 'ends_on' => $today->copy()->addDays(120)->toDateString()]);
    [$origin, $cover] = [User::factory()->create(), User::factory()->create()];
    $origin->assignRole(RoleEnum::Teacher->value);
    $cover->assignRole(RoleEnum::Teacher->value);
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '5-A']);
    $subject = Subject::factory()->create(['unit_id' => $unit->id, 'name' => 'IPAS']);
    $period = LessonPeriod::query()->create(['unit_id' => $unit->id, 'weekday' => null, 'name' => 'JP 1', 'starts_at' => '00:00', 'ends_at' => '23:59', 'kind' => LessonPeriodKind::Lesson, 'sort_order' => 1, 'is_break' => false]);
    $cell = LessonSchedule::query()->create(['classroom_id' => $classroom->id, 'weekday' => $today->dayOfWeekIso, 'lesson_period_id' => $period->id, 'subject_id' => $subject->id, 'teacher_id' => $origin->id]);
    TeachingSession::query()->forceCreate([
        'lesson_schedule_id' => $cell->id, 'session_date' => $today->toDateString(), 'classroom_id' => $classroom->id, 'subject_id' => $subject->id,
        'lesson_period_id' => $period->id, 'original_teacher_id' => $origin->id, 'actual_teacher_id' => $cover->id, 'status' => TeachingSession::SUBSTITUTED,
    ]);

    $this->actingAs($origin)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->has('teacher.today.items', 0));
    $this->actingAs($cover)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('teacher.today.items', 1)
        ->where('teacher.today.items.0.substitute', true));
});

test('presensi dan izin rombel disembunyikan untuk pengguna yang bukan wali kelas, tetapi tampil untuk wali kelas', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $advisor = User::factory()->create();
    $advisor->assignRole(RoleEnum::FoundationAdvisor->value);
    $homeroom = User::factory()->create();
    $homeroom->assignRole(RoleEnum::Teacher->value);
    Classroom::factory()->for($unit)->for($year)->create(['homeroom_teacher_id' => $homeroom->id]);
    $plain = User::factory()->create();
    $plain->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($advisor)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('attendance', null)->where('leaves', null));
    $this->actingAs($plain)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('attendance', null)->where('leaves', null));
    $this->actingAs($homeroom)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('attendance.scope', 'homeroom')->has('leaves'));
});

test('guru BK mendapat butir perhatian tindak lanjut konseling yang jatuh tempo', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $bk = User::factory()->create();
    $bk->assignRole(RoleEnum::Counselor->value);
    $student = Student::factory()->for($unit)->create();
    CounselingSession::query()->forceCreate([
        'student_id' => $student->id, 'academic_year_id' => $year->id, 'counselor_id' => $bk->id, 'session_date' => now()->subWeek()->toDateString(),
        'kind' => 'individual', 'category' => 'perilaku', 'problem' => 'Contoh', 'action' => 'Contoh', 'follow_up_on' => now()->subDay()->toDateString(), 'status' => 'open',
    ]);

    $items = app(StaffDashboardService::class)->attention($bk, null, $year->id);
    expect(collect($items)->firstWhere('key', 'counseling_followups')['count'] ?? null)->toBe(1);
});
