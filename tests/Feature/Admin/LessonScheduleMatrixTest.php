<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Building;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\Room;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->year = AcademicYear::factory()->active()->create();
    $this->a = Classroom::factory()->for($this->unit)->for($this->year)->create(['grade' => '1', 'name' => '1-A']);
    $this->b = Classroom::factory()->for($this->unit)->for($this->year)->create(['grade' => '1', 'name' => '1-B']);
    $this->subject = Subject::factory()->for($this->unit)->create(['code' => 'MTK', 'name' => 'Matematika']);
    $this->teacher = User::factory()->create(['name' => 'Pak Budi']);
    $this->teacher->assignRole(RoleEnum::Teacher->value);
    $this->jp1 = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 1', 'starts_at' => '07:30', 'ends_at' => '08:05', 'sort_order' => 1]);
    $this->rest = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'Istirahat', 'starts_at' => '08:05', 'ends_at' => '08:20', 'sort_order' => 2, 'kind' => 'break']);
    TeachingAssignment::query()->create([
        'user_id' => $this->teacher->id, 'subject_id' => $this->subject->id, 'classroom_id' => $this->a->id,
        'academic_year_id' => $this->year->id, 'periods_per_week' => 2,
    ]);
});

test('hanya pengelola rombel yang bisa membuka editor matriks', function (): void {
    $this->get(route('admin.lesson-schedules.matrix'))->assertRedirect();
    $this->actingAs($this->teacher)->get(route('admin.lesson-schedules.matrix'))->assertForbidden();
});

test('matriks memuat rombel, jam hari itu, pilihan penugasan, dan masalah terbaru setelah simpan', function (): void {
    $url = route('admin.lesson-schedules.matrix', ['unit' => $this->unit->id, 'day' => 2]);

    $this->actingAs($this->admin)->get($url)
        ->assertInertia(fn (Assert $page) => $page->component('admin/academic/lesson-schedule-matrix')
            ->where('day', 2)
            ->has('days', 5)
            ->where('classrooms.0.name', '1-A')
            ->where('periods.1.is_lesson', false)
            ->where('options.'.$this->a->id.'.0.subject_code', 'MTK')
            ->where('options.'.$this->a->id.'.0.remaining', 2)
            ->where('check.summary.warnings', 1));

    // Simpan dari matriks (tanpa ruang), lalu halaman memuat sel & sisa jam terbaru.
    $this->actingAs($this->admin)->from($url)->post(route('admin.lesson-schedules.plot'), [
        'classroom_id' => $this->a->id, 'weekday' => 2, 'lesson_period_id' => $this->jp1->id,
        'subject_id' => $this->subject->id, 'teacher_id' => $this->teacher->id,
    ])->assertRedirect($url);

    $this->actingAs($this->admin)->get($url)
        ->assertInertia(fn (Assert $page) => $page
            ->where('cells.0.subject_code', 'MTK')
            ->where('cells.0.teachers', 'Pak Budi')
            ->where('options.'.$this->a->id.'.0.remaining', 1)
            ->where('check.issues.0.code', 'load_under'));

    // Kosongkan dari matriks.
    $this->actingAs($this->admin)->post(route('admin.lesson-schedules.clear'), [
        'classroom_id' => $this->a->id, 'weekday' => 2, 'lesson_period_id' => $this->jp1->id,
    ])->assertSessionHasNoErrors();
    expect(LessonSchedule::query()->count())->toBe(0);
});

test('simpan dari matriks mempertahankan ruang sel', function (): void {
    $building = Building::query()->create(['unit_id' => $this->unit->id, 'code' => 'G', 'name' => 'Gedung']);
    $room = Room::query()->create(['building_id' => $building->id, 'code' => 'L', 'name' => 'Lab']);
    $payload = ['classroom_id' => $this->a->id, 'weekday' => 1, 'lesson_period_id' => $this->jp1->id, 'subject_id' => $this->subject->id, 'teacher_id' => $this->teacher->id];

    $this->actingAs($this->admin)->post(route('admin.lesson-schedules.plot'), [...$payload, 'room_id' => $room->id])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.lesson-schedules.plot'), $payload)->assertSessionHasNoErrors();
    expect(LessonSchedule::query()->sole()->room_id)->toBe($room->id);

    // Form per rombel yang mengirim ruang kosong tetap bisa melepas ruang.
    $this->actingAs($this->admin)->post(route('admin.lesson-schedules.plot'), [...$payload, 'room_id' => null])->assertSessionHasNoErrors();
    expect(LessonSchedule::query()->sole()->room_id)->toBeNull();
});
