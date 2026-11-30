<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Building;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\Room;
use App\Models\Subject;
use App\Models\TeacherUnavailability;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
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
    $this->teacher = User::factory()->create();
    $this->teacher->assignRole(RoleEnum::Teacher->value);
    $this->period = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 1', 'starts_at' => '07:30', 'ends_at' => '08:05', 'sort_order' => 1, 'is_break' => false]);
});

test('slot jam divalidasi dan fitur nonaktif menutup menu jadwal', function (): void {
    $this->actingAs($this->admin)->post(route('admin.lesson-periods.store'), [
        'unit_id' => $this->unit->id, 'name' => 'JP 2', 'starts_at' => '09:00', 'ends_at' => '08:00', 'sort_order' => 2, 'kind' => 'lesson',
    ])->assertSessionHasErrors('ends_at');

    app(FeatureFlags::class)->update([Feature::LessonSchedule->value => false], $this->admin);
    $this->actingAs($this->admin)->get(route('admin.lesson-schedules.index'))->assertNotFound();
});

test('plot jadwal, kelas paralel, dan bentrok guru', function (): void {
    $payload = fn (Classroom $c, array $extra = []) => [
        'classroom_id' => $c->id, 'weekday' => 1, 'lesson_period_id' => $this->period->id,
        'subject_id' => $this->subject->id, 'teacher_id' => $this->teacher->id, ...$extra,
    ];

    // Gabung paralel: satu guru mengajar 1-A dan 1-B bersamaan.
    $this->actingAs($this->admin)->post(route('admin.lesson-schedules.plot'), $payload($this->a, ['parallel_ids' => [$this->b->id]]))
        ->assertSessionHasNoErrors();
    expect(LessonSchedule::query()->count())->toBe(2);

    // Rombel lain tanpa digabung → bentrok guru.
    $c = Classroom::factory()->for($this->unit)->for($this->year)->create(['grade' => '2', 'name' => '2-A']);
    $this->actingAs($this->admin)->post(route('admin.lesson-schedules.plot'), $payload($c))
        ->assertSessionHasErrors('teacher_id');

    $this->actingAs($this->admin)->get(route('admin.lesson-schedules.index', ['unit' => $this->unit->id, 'classroom' => $this->a->id]))
        ->assertInertia(fn (Assert $page) => $page->component('admin/academic/lesson-schedule')
            ->where('cells.0.subject', 'Matematika')->has('periods', 1));

    $this->actingAs($this->admin)->post(route('admin.lesson-schedules.clear'), ['classroom_id' => $this->a->id, 'weekday' => 1, 'lesson_period_id' => $this->period->id])
        ->assertSessionHasNoErrors();
    expect(LessonSchedule::query()->count())->toBe(1);

    // Slot yang masih dipakai tidak bisa dihapus.
    $this->actingAs($this->admin)->delete(route('admin.lesson-periods.destroy', $this->period))->assertSessionHasErrors('master');
});

test('T-1701: slot khusus hari menggantikan slot umum, hari libur & slot non-pelajaran tidak bisa diplot', function (): void {
    $plot = fn (int $weekday, LessonPeriod $period) => $this->actingAs($this->admin)->post(route('admin.lesson-schedules.plot'), [
        'classroom_id' => $this->a->id, 'weekday' => $weekday, 'lesson_period_id' => $period->id,
        'subject_id' => $this->subject->id, 'teacher_id' => $this->teacher->id,
    ]);

    // Slot khusus Jumat → slot umum tidak berlaku di hari Jumat.
    $this->actingAs($this->admin)->post(route('admin.lesson-periods.store'), [
        'unit_id' => $this->unit->id, 'weekday' => '5', 'name' => 'JP 1', 'starts_at' => '07:00', 'ends_at' => '07:30', 'sort_order' => 1, 'kind' => 'lesson',
    ])->assertSessionHasNoErrors();
    $friday = LessonPeriod::query()->where('weekday', 5)->sole();
    $plot(5, $this->period)->assertSessionHasErrors('lesson_period_id');
    $plot(5, $friday)->assertSessionHasNoErrors();
    $plot(1, $friday)->assertSessionHasErrors('lesson_period_id');

    // Sabtu & Minggu = akhir pekan bawaan.
    $plot(6, $this->period)->assertSessionHasErrors('weekday');

    // Slot upacara tidak bisa diisi mapel; is_break ikut tersinkron.
    $this->actingAs($this->admin)->post(route('admin.lesson-periods.store'), [
        'unit_id' => $this->unit->id, 'weekday' => 'all', 'name' => 'Upacara', 'starts_at' => '07:00', 'ends_at' => '07:30', 'sort_order' => 0, 'kind' => 'ceremony',
    ])->assertSessionHasNoErrors();
    $ceremony = LessonPeriod::query()->where('name', 'Upacara')->sole();
    expect($ceremony->weekday)->toBeNull()->and($ceremony->is_break)->toBeTrue();
    $plot(1, $ceremony)->assertSessionHasErrors('lesson_period_id');

    $this->actingAs($this->admin)->get(route('admin.lesson-schedules.index', ['unit' => $this->unit->id, 'classroom' => $this->a->id]))
        ->assertInertia(fn (Assert $page) => $page->has('weekdays', 5)
            ->where('dayPeriodIds.5', [$friday->id])
            ->where('dayPeriodIds.1', [$ceremony->id, $this->period->id]));
});

test('T-1701: preset jenjang hanya untuk unit kosong', function (): void {
    $empty = Unit::factory()->create(['code' => 'MTS']);

    $this->actingAs($this->admin)->post(route('admin.lesson-periods.preset'), ['unit_id' => $empty->id, 'preset' => 'mts'])
        ->assertSessionHasNoErrors();
    expect(LessonPeriod::query()->where('unit_id', $empty->id)->whereNull('weekday')->count())->toBe(10)
        ->and(LessonPeriod::query()->where('unit_id', $empty->id)->where('weekday', 5)->count())->toBe(6)
        ->and(LessonPeriod::query()->where('unit_id', $empty->id)->where('kind', 'worship')->count())->toBe(1);

    $this->actingAs($this->admin)->post(route('admin.lesson-periods.preset'), ['unit_id' => $this->unit->id, 'preset' => 'mi'])
        ->assertSessionHasErrors('preset');

    $teacher = $this->teacher;
    $this->actingAs($teacher)->post(route('admin.lesson-periods.preset'), ['unit_id' => $empty->id, 'preset' => 'mi'])->assertForbidden();
});

test('T-1702: ketersediaan guru disimpan per unit dan menjadi peringatan saat diplot', function (): void {
    $other = Unit::factory()->create(['code' => 'RA']);
    $otherPeriod = LessonPeriod::query()->create(['unit_id' => $other->id, 'name' => 'JP 1', 'starts_at' => '07:30', 'ends_at' => '08:00', 'sort_order' => 1]);

    $this->actingAs($this->teacher)->get(route('admin.teacher-availability.index'))->assertForbidden();

    // Slot dari unit lain ditolak.
    $this->actingAs($this->admin)->put(route('admin.teacher-availability.update'), [
        'unit_id' => $this->unit->id, 'teacher_id' => $this->teacher->id,
        'slots' => [['weekday' => 1, 'lesson_period_id' => $otherPeriod->id]],
    ])->assertSessionHasErrors('slots');

    $this->actingAs($this->admin)->put(route('admin.teacher-availability.update'), [
        'unit_id' => $this->unit->id, 'teacher_id' => $this->teacher->id,
        'slots' => [['weekday' => 1, 'lesson_period_id' => $this->period->id], ['weekday' => 1, 'lesson_period_id' => $this->period->id]],
    ])->assertSessionHasNoErrors();
    expect(TeacherUnavailability::query()->count())->toBe(1);

    $this->actingAs($this->admin)->get(route('admin.teacher-availability.index', ['unit' => $this->unit->id, 'teacher' => $this->teacher->id]))
        ->assertInertia(fn (Assert $page) => $page->component('admin/academic/teacher-availability')
            ->where('blocked', ['1-'.$this->period->id])->has('days', 5));

    // Plot di jam tak tersedia tetap tersimpan, dengan toast peringatan.
    $this->actingAs($this->admin)->post(route('admin.lesson-schedules.plot'), [
        'classroom_id' => $this->a->id, 'weekday' => 1, 'lesson_period_id' => $this->period->id,
        'subject_id' => $this->subject->id, 'teacher_id' => $this->teacher->id,
    ])->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'warning');
    expect(LessonSchedule::query()->count())->toBe(1);

    // Kosongkan semua.
    $this->actingAs($this->admin)->put(route('admin.teacher-availability.update'), [
        'unit_id' => $this->unit->id, 'teacher_id' => $this->teacher->id, 'slots' => [],
    ])->assertSessionHasNoErrors();
    expect(TeacherUnavailability::query()->count())->toBe(0);
});

test('T-1703: target jam per minggu pada penugasan', function (): void {
    $assignment = TeachingAssignment::query()->create([
        'user_id' => $this->teacher->id, 'subject_id' => $this->subject->id, 'classroom_id' => $this->a->id, 'academic_year_id' => $this->year->id,
    ]);
    expect($assignment->refresh()->periods_per_week)->toBeNull();

    $this->actingAs($this->admin)->patch(route('admin.cbt.assignments.load.update', $assignment), ['periods_per_week' => 41])
        ->assertSessionHasErrors('periods_per_week');
    $this->actingAs($this->admin)->patch(route('admin.cbt.assignments.load.update', $assignment), ['periods_per_week' => 4])
        ->assertSessionHasNoErrors();
    expect($assignment->refresh()->periods_per_week)->toBe(4);
    $this->actingAs($this->admin)->patch(route('admin.cbt.assignments.load.update', $assignment), ['periods_per_week' => null]);
    expect($assignment->refresh()->periods_per_week)->toBeNull();

    $this->actingAs($this->teacher)->patch(route('admin.cbt.assignments.load.update', $assignment), ['periods_per_week' => 2])->assertForbidden();

    // Dibuat sekaligus dari form penugasan.
    $this->actingAs($this->admin)->post(route('admin.cbt.assignments.store'), [
        'user_id' => $this->teacher->id, 'subject_id' => $this->subject->id, 'classroom_id' => $this->b->id,
        'academic_year_id' => $this->year->id, 'periods_per_week' => 5,
    ])->assertSessionHasNoErrors();
    expect(TeachingAssignment::query()->where('classroom_id', $this->b->id)->value('periods_per_week'))->toBe(5);
});

test('T-1704: team teaching dicek bentrok untuk semua guru, bentrok ruang ditolak', function (): void {
    $co = User::factory()->create(['name' => 'Bu Siti']);
    $co->assignRole(RoleEnum::Teacher->value);
    $c = Classroom::factory()->for($this->unit)->for($this->year)->create(['grade' => '2', 'name' => '2-A']);
    $building = Building::query()->create(['unit_id' => $this->unit->id, 'code' => 'GA', 'name' => 'Gedung A']);
    $lab = Room::query()->create(['building_id' => $building->id, 'code' => 'LAB1', 'name' => 'Lab IPA']);
    $plot = fn (Classroom $k, array $extra) => $this->actingAs($this->admin)->post(route('admin.lesson-schedules.plot'), [
        'classroom_id' => $k->id, 'weekday' => 1, 'lesson_period_id' => $this->period->id, 'subject_id' => $this->subject->id, ...$extra,
    ]);

    $plot($this->a, ['teacher_id' => $this->teacher->id, 'co_teacher_ids' => [$co->id], 'room_id' => $lab->id])->assertSessionHasNoErrors();
    $cell = LessonSchedule::query()->sole();
    expect($cell->teacher_id)->toBe($this->teacher->id)
        ->and($cell->teachers->pluck('id')->all())->toBe([$this->teacher->id, $co->id]);

    // Guru pendamping juga tidak boleh di rombel lain pada jam yang sama.
    $other = User::factory()->create();
    $other->assignRole(RoleEnum::Teacher->value);
    $plot($c, ['teacher_id' => $co->id])->assertSessionHasErrors('teacher_id');

    // Ruang yang sama ditolak; tanpa ruang boleh.
    $plot($c, ['teacher_id' => $other->id, 'room_id' => $lab->id])->assertSessionHasErrors('room_id');
    $plot($c, ['teacher_id' => $other->id])->assertSessionHasNoErrors();

    // Mengganti sel menghapus guru pendamping lama; jadwal saya ikut menampilkan sel team teaching.
    $this->actingAs($co)->get(route('admin.lesson-schedules.mine'))
        ->assertInertia(fn (Assert $page) => $page->where('totalLessons', 1));
    $plot($this->a, ['teacher_id' => $this->teacher->id])->assertSessionHasNoErrors();
    expect($cell->refresh()->teachers->pluck('id')->all())->toBe([$this->teacher->id]);

    // Penulis langsung (seeder) tetap tercatat di tabel guru.
    $direct = LessonSchedule::query()->create(['classroom_id' => $this->b->id, 'weekday' => 2, 'lesson_period_id' => $this->period->id, 'subject_id' => $this->subject->id, 'teacher_id' => $other->id]);
    expect($direct->teachers->pluck('id')->all())->toBe([$other->id]);
});
