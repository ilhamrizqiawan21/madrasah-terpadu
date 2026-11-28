<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\GuardianRelation;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Services\Guardian\GuardianHomeSummaryService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('beranda wali hanya memuat data anak sendiri, menyembunyikan kartu tanpa data, dan memakai cache 60 detik per anak', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $ownChild = Student::factory()->for($unit)->create(['name' => 'Anak Sendiri']);
    Student::factory()->for($unit)->create(['name' => 'Anak Lain']);

    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(RoleEnum::Guardian->value);
    $guardian = Guardian::query()->create([
        'user_id' => $user->id,
        'name' => $user->name,
        'phone' => '081400000001',
        'relation' => GuardianRelation::Father,
    ]);
    $guardian->students()->attach($ownChild->id, ['relation' => GuardianRelation::Father->value, 'is_primary' => true]);

    $this->actingAs($user)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/home')
            ->where('home.student.id', $ownChild->id)
            ->where('home.student.name', 'Anak Sendiri')
            ->where('home.cards', [])
        );

    $key = GuardianHomeSummaryService::cacheKey($ownChild->id);
    expect(Cache::has($key))->toBeTrue();

    app(GuardianHomeSummaryService::class)->invalidate($ownChild->id);
    expect(Cache::has($key))->toBeFalse();
});

test('beranda wali menampilkan jadwal pelajaran hari ini saat fitur aktif dan menyembunyikannya saat nonaktif', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 08:00:00', 'Asia/Makassar')); // Senin (weekday 1)

    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->create(['is_active' => true]);
    $classroom = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id]);
    $student = Student::factory()->for($unit)->create();
    Enrollment::query()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
    ]);

    $teacher = User::factory()->create(['name' => 'Ustadz Ahmad']);
    $subject = Subject::query()->create(['unit_id' => $unit->id, 'code' => 'MTK', 'name' => 'Matematika', 'is_active' => true]);
    $period = LessonPeriod::query()->create([
        'unit_id' => $unit->id,
        'name' => 'Jam 1',
        'starts_at' => '07:30',
        'ends_at' => '08:10',
        'sort_order' => 1,
        'is_break' => false,
    ]);
    LessonSchedule::query()->create([
        'classroom_id' => $classroom->id,
        'weekday' => 1,
        'lesson_period_id' => $period->id,
        'subject_id' => $subject->id,
        'teacher_id' => $teacher->id,
    ]);

    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(RoleEnum::Guardian->value);
    $guardian = Guardian::query()->create([
        'user_id' => $user->id,
        'name' => $user->name,
        'phone' => '081400000002',
        'relation' => GuardianRelation::Father,
    ]);
    $guardian->students()->attach($student->id, ['relation' => GuardianRelation::Father->value, 'is_primary' => true]);

    app(FeatureFlags::class)->update([Feature::LessonSchedule->value => true], $user);

    $this->actingAs($user)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('home.lesson_schedule.0.subject', 'Matematika')
            ->where('home.lesson_schedule.0.teacher', 'Ustadz Ahmad')
            ->where('home.lesson_schedule.0.starts_at', '07:30')
        );

    app(FeatureFlags::class)->update([Feature::LessonSchedule->value => false], $user);
    app(GuardianHomeSummaryService::class)->invalidate($student->id);

    $this->actingAs($user)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('home.lesson_schedule', null)
        );
});
