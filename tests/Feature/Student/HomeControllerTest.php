<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-05 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
});

afterEach(fn () => Carbon::setTestNow());

test('beranda resmi hanya memuat data siswa yang sedang masuk dan tidak memuat tagihan', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroomA = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'name' => '1-A']);
    $classroomB = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'name' => '1-B']);
    $userA = User::factory()->create(['name' => 'Siswa A']);
    $userB = User::factory()->create(['name' => 'Siswa B']);
    $userA->assignRole(RoleEnum::Student->value);
    $userB->assignRole(RoleEnum::Student->value);
    $studentA = Student::factory()->for($unit)->create(['user_id' => $userA->id, 'name' => 'Siswa A']);
    $studentB = Student::factory()->for($unit)->create(['user_id' => $userB->id, 'name' => 'Siswa B']);
    Enrollment::query()->create(['student_id' => $studentA->id, 'classroom_id' => $classroomA->id, 'academic_year_id' => $year->id]);
    Enrollment::query()->create(['student_id' => $studentB->id, 'classroom_id' => $classroomB->id, 'academic_year_id' => $year->id]);
    $subject = Subject::query()->create(['unit_id' => $unit->id, 'code' => 'MTK', 'name' => 'Matematika', 'is_active' => true]);
    Assignment::query()->create([
        'classroom_id' => $classroomA->id,
        'subject_id' => $subject->id,
        'teacher_id' => $userA->id,
        'title' => 'Tugas Siswa A',
        'due_at' => now()->addDay(),
    ]);
    Assignment::query()->create([
        'classroom_id' => $classroomB->id,
        'subject_id' => $subject->id,
        'teacher_id' => $userB->id,
        'title' => 'Tugas Siswa B',
        'due_at' => now()->addDay(),
    ]);

    $this->actingAs($userA)
        ->get(route('student.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/home')
            ->where('student.id', $studentA->id)
            ->where('student.classroom', '1-A')
            ->has('assignments', 1)
            ->where('assignments.0.title', 'Tugas Siswa A')
            ->missing('billing')
            ->missing('invoices'));

    $this->actingAs($userA)
        ->get(route('student.portal.billing'))
        ->assertRedirect(route('student.home'));

    $this->actingAs($userA)
        ->get(route('student.portal.account'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/account')
            ->where('student.id', $studentA->id));
});

test('sapaan konversi hanya tampil sekali dan penutupannya tersimpan pada siswa yang masuk', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create(['starts_on' => '2026-07-01']);
    $classroom = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'name' => '2-A']);
    $user = User::factory()->create();
    $user->assignRole(RoleEnum::Student->value);
    $student = Student::factory()->for($unit)->create(['user_id' => $user->id]);
    Enrollment::query()->create(['student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id]);
    $wave = PpdbWave::query()->create([
        'unit_id' => $unit->id,
        'academic_year_id' => $year->id,
        'name' => 'Gelombang Uji',
        'quota' => 10,
        'form_fee' => 0,
        'opens_on' => '2026-01-01',
        'closes_on' => '2026-06-30',
        'is_active' => true,
    ]);
    PpdbApplicant::query()->create([
        'unit_id' => $unit->id,
        'ppdb_wave_id' => $wave->id,
        'registration_number' => 'MI-TEST-2418',
        'name' => $student->name,
        'gender' => 'L',
        'parent_phone' => '081234567890',
        'guardian_type' => 'father',
        'created_by' => null,
    ]);
    PpdbApplicant::query()->sole()->forceFill([
        'status' => PpdbApplicant::CONVERTED,
        'decision' => 'passed',
        'student_id' => $student->id,
        'user_id' => $user->id,
        'converted_at' => now()->subDay(),
    ])->save();

    $this->actingAs($user)
        ->get(route('student.home'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('welcome.classroom', '2-A')
            ->where('welcome.converted_at', now()->subDay()->toIso8601String()));

    $this->actingAs($user)
        ->post(route('student.welcome.dismiss'))
        ->assertRedirect();

    expect($student->fresh()->welcome_seen_at)->not->toBeNull();

    $this->actingAs($user)
        ->get(route('student.home'))
        ->assertInertia(fn (Assert $page) => $page->where('welcome', null));
});

test('akun siswa tanpa data rombel tetap berhasil dimuat sebagai keadaan kosong', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $user = User::factory()->create();
    $user->assignRole(RoleEnum::Student->value);
    $student = Student::factory()->for($unit)->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get(route('student.home'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('student.id', $student->id)
            ->where('student.classroom', null)
            ->where('todaySchedule', [])
            ->where('assignments', [])
            ->where('openExams', []));
});

test('akun siswa tanpa tautan data siswa tidak dapat membaca data akun lain', function (): void {
    $user = User::factory()->create();
    $user->assignRole(RoleEnum::Student->value);
    Student::factory()->create();

    $this->actingAs($user)
        ->get(route('student.home'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/home')
            ->where('student', null)
            ->where('assignments', [])
            ->where('todaySchedule', []));

    $this->actingAs($user)->get(route('student.portal.account'))->assertRedirect(route('student.home'));
});

test('menu dan data siswa mengikuti fitur yang aktif', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->create([
        'unit_id' => $unit->id,
        'academic_year_id' => $year->id,
    ]);
    $user = User::factory()->create();
    $user->assignRole(RoleEnum::Student->value);
    $student = Student::factory()->for($unit)->create(['user_id' => $user->id]);
    Enrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
    ]);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    app(FeatureFlags::class)->update([
        Feature::LessonSchedule->value => false,
        Feature::Behavior->value => false,
        Feature::Quran->value => false,
        Feature::Attendance->value => false,
    ], $admin);

    $this->actingAs($user)
        ->get(route('student.home'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('studentFeatures.lesson_schedule', false)
            ->where('studentFeatures.behavior', false)
            ->where('studentFeatures.quran', false)
            ->where('studentFeatures.attendance', false)
            ->where('todaySchedule', [])
            ->where('points', null));

    $this->actingAs($user)->get(route('student.schedule'))->assertNotFound();
    $this->actingAs($user)->get(route('student.points'))->assertNotFound();
    $this->actingAs($user)->get(route('student.memorization'))->assertNotFound();
    $this->actingAs($user)->get(route('student.attendance'))->assertNotFound();
});
