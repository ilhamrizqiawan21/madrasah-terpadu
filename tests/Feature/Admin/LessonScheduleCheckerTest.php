<?php

declare(strict_types=1);

use App\Models\AcademicYear;
use App\Models\Building;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\LessonScheduleTeacher;
use App\Models\Room;
use App\Models\Subject;
use App\Models\TeacherUnavailability;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\LessonScheduleChecker;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->year = AcademicYear::factory()->active()->create();
    $this->a = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-A']);
    $this->b = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-B']);
    $this->mtk = Subject::factory()->for($this->unit)->create(['code' => 'MTK', 'name' => 'Matematika']);
    $this->ipa = Subject::factory()->for($this->unit)->create(['code' => 'IPA', 'name' => 'IPA']);
    $this->guru = User::factory()->create(['name' => 'Pak Budi']);
    $this->jp1 = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 1', 'starts_at' => '07:30', 'ends_at' => '08:05', 'sort_order' => 1]);
    $this->jp2 = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 2', 'starts_at' => '08:05', 'ends_at' => '08:40', 'sort_order' => 2]);
    $this->cell = fn (Classroom $c, int $day, LessonPeriod $p, Subject $s, User $t, ?int $room = null): LessonSchedule => LessonSchedule::query()->create([
        'classroom_id' => $c->id, 'weekday' => $day, 'lesson_period_id' => $p->id, 'subject_id' => $s->id, 'teacher_id' => $t->id, 'room_id' => $room,
    ]);
    $this->check = fn (): array => app(LessonScheduleChecker::class)->check($this->unit->refresh(), $this->year->id);
    $this->codes = fn (array $r): array => collect($r['issues'])->pluck('code')->sort()->values()->all();
    $this->assign = fn (Subject $s, Classroom $c, ?int $target): TeachingAssignment => TeachingAssignment::query()->create([
        'user_id' => $this->guru->id, 'subject_id' => $s->id, 'classroom_id' => $c->id, 'academic_year_id' => $this->year->id, 'periods_per_week' => $target,
    ]);
});

test('jadwal bersih tanpa masalah', function (): void {
    ($this->assign)($this->mtk, $this->a, 1);
    ($this->cell)($this->a, 1, $this->jp1, $this->mtk, $this->guru);

    $r = ($this->check)();
    expect($r['issues'])->toBe([])
        ->and($r['loads'][0])->toMatchArray(['target' => 1, 'placed' => 1, 'remaining' => 0]);
});

test('bentrok guru termasuk guru pendamping; kelas paralel mapel sama bukan bentrok', function (): void {
    ($this->cell)($this->a, 1, $this->jp1, $this->mtk, $this->guru);
    ($this->cell)($this->b, 1, $this->jp1, $this->mtk, $this->guru);
    expect(($this->codes)(($this->check)()))->not->toContain('teacher_clash');

    $co = User::factory()->create(['name' => 'Bu Siti']);
    $c = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '2-A']);
    $x = ($this->cell)($c, 1, $this->jp1, $this->ipa, $co);
    LessonScheduleTeacher::query()->create(['lesson_schedule_id' => $x->id, 'user_id' => $this->guru->id, 'weekday' => 1, 'lesson_period_id' => $this->jp1->id]);

    $issue = collect(($this->check)()['issues'])->firstWhere('code', 'teacher_clash');
    expect($issue['level'])->toBe('error')
        ->and($issue['message'])->toContain('Pak Budi')
        ->and($issue['weekday'])->toBe(1);
});

test('bentrok ruang', function (): void {
    $building = Building::query()->create(['unit_id' => $this->unit->id, 'code' => 'G', 'name' => 'Gedung']);
    $room = Room::query()->create(['building_id' => $building->id, 'code' => 'L', 'name' => 'Lab']);
    ($this->cell)($this->a, 2, $this->jp1, $this->mtk, $this->guru, $room->id);
    ($this->cell)($this->b, 2, $this->jp1, $this->ipa, User::factory()->create(), $room->id);

    expect(($this->codes)(($this->check)()))->toContain('room_clash');
});

test('guru tak tersedia menjadi peringatan', function (): void {
    TeacherUnavailability::query()->create(['user_id' => $this->guru->id, 'unit_id' => $this->unit->id, 'weekday' => 1, 'lesson_period_id' => $this->jp1->id]);
    ($this->cell)($this->a, 1, $this->jp1, $this->mtk, $this->guru);

    expect(collect(($this->check)()['issues'])->firstWhere('code', 'teacher_unavailable')['level'])->toBe('warning');
});

test('beban kurang dan lebih; penugasan tanpa target tidak diperiksa', function (): void {
    ($this->assign)($this->mtk, $this->a, 3);
    ($this->assign)($this->ipa, $this->a, 1);
    ($this->assign)($this->mtk, $this->b, null);
    ($this->cell)($this->a, 1, $this->jp1, $this->mtk, $this->guru);
    ($this->cell)($this->a, 2, $this->jp1, $this->ipa, $this->guru);
    ($this->cell)($this->a, 2, $this->jp2, $this->ipa, $this->guru);
    ($this->cell)($this->b, 3, $this->jp1, $this->mtk, $this->guru);

    $r = ($this->check)();
    expect(($this->codes)($r))->toBe(['load_over', 'load_under'])
        ->and(collect($r['loads'])->firstWhere('classroom_id', $this->b->id)['remaining'])->toBeNull()
        ->and(collect($r['issues'])->firstWhere('code', 'load_under')['message'])->toContain('1 dari 3 jam, kurang 2');
});

test('sel tanpa penugasan dan sel di slot yang tidak berlaku', function (): void {
    ($this->cell)($this->a, 1, $this->jp1, $this->mtk, $this->guru);
    // Sabtu = akhir pekan bawaan.
    ($this->cell)($this->a, 6, $this->jp1, $this->mtk, $this->guru);

    $r = ($this->check)();
    expect(($this->codes)($r))->toContain('no_assignment', 'invalid_slot')
        ->and($r['summary']['errors'])->toBe(1)
        ->and($r['issues'][0]['code'])->toBe('invalid_slot');
});

test('jumlah kueri tetap (tanpa N+1)', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->check)();

        return count(DB::getQueryLog());
    };
    ($this->cell)($this->a, 1, $this->jp1, $this->mtk, $this->guru);
    $few = $count();

    foreach ([2, 3, 4, 5] as $day) {
        foreach ([$this->jp1, $this->jp2] as $p) {
            ($this->cell)($this->a, $day, $p, $this->ipa, User::factory()->create());
            ($this->cell)($this->b, $day, $p, $this->mtk, User::factory()->create());
        }
    }

    expect($count())->toBe($few)->toBeLessThanOrEqual(12);
});
