<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\LessonScheduleTeacher;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\LessonScheduleExport;
use App\Services\Documents\Letterhead;
use Database\Seeders\RolesAndPermissionsSeeder;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
    $this->head = User::factory()->create(['name' => 'Ibu Kepala']);
    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Amal Jaya', 'head_user_id' => $this->head->id]);
    StaffProfile::query()->create(['user_id' => $this->head->id, 'unit_id' => $this->unit->id, 'nip' => '197001012000031001']);
    $this->year = AcademicYear::factory()->active()->create();
    $this->a = Classroom::factory()->for($this->unit)->for($this->year)->create(['grade' => '1', 'name' => '1-A']);
    $this->b = Classroom::factory()->for($this->unit)->for($this->year)->create(['grade' => '1', 'name' => '1-B']);
    $this->mtk = Subject::factory()->for($this->unit)->create(['code' => 'MTK', 'name' => 'Matematika']);
    $this->budi = User::factory()->create(['name' => 'Pak Budi']);
    $this->siti = User::factory()->create(['name' => 'Bu Siti']);
    $jp1 = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 1', 'starts_at' => '07:30', 'ends_at' => '08:05', 'sort_order' => 1]);
    $jp2 = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 2', 'starts_at' => '08:05', 'ends_at' => '08:40', 'sort_order' => 2]);
    $cell = fn (Classroom $c, int $day, LessonPeriod $p, User $t): LessonSchedule => LessonSchedule::query()->create([
        'classroom_id' => $c->id, 'weekday' => $day, 'lesson_period_id' => $p->id, 'subject_id' => $this->mtk->id, 'teacher_id' => $t->id,
    ]);
    $cell($this->a, 1, $jp1, $this->budi);
    $cell($this->a, 2, $jp2, $this->budi);
    $team = $cell($this->b, 1, $jp2, $this->budi);
    LessonScheduleTeacher::query()->create(['lesson_schedule_id' => $team->id, 'user_id' => $this->siti->id, 'weekday' => 1, 'lesson_period_id' => $jp2->id]);
});

test('rekap beban = jumlah jam terpasang per guru, team teaching dihitung untuk tiap guru', function (): void {
    $data = app(LessonScheduleExport::class)->build($this->unit, $this->year->id);

    expect($data['recap'])->toHaveCount(2)
        ->and($data['recap'][0])->toMatchArray(['name' => 'Bu Siti', 'total' => 1])
        ->and($data['recap'][1])->toMatchArray(['name' => 'Pak Budi', 'total' => 3, 'items' => ['Matematika 1-A (2)', 'Matematika 1-B (1)']])
        ->and($data['total'])->toBe(4)
        ->and($data['days'])->toHaveCount(5)
        ->and($data['days'][0]['rows'][0]['cells'][0])->toBe(['code' => 'MTK', 'teachers' => 'Pak Budi'])
        ->and($data['days'][0]['rows'][1]['cells'][1]['teachers'])->toBe('Pak Budi, Bu Siti')
        ->and(app(LessonScheduleExport::class)->headNip($this->unit))->toBe('197001012000031001');
});

test('cetak induk PDF (unduh & pratinjau) dan Excel dua lembar; hanya pengelola rombel', function (): void {
    $guru = User::factory()->create();
    $guru->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($guru)->get(route('admin.lesson-schedules.master', ['unit' => $this->unit->id, 'export' => 'pdf']))->assertForbidden();

    $this->actingAs($this->admin)->get(route('admin.lesson-schedules.master', ['unit' => $this->unit->id, 'export' => 'pdf']))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="jadwal-induk-mi-'.now('Asia/Makassar')->format('Ymd').'.pdf"');
    $this->actingAs($this->admin)->get(route('admin.lesson-schedules.master', ['unit' => $this->unit->id, 'export' => 'pdf', 'preview' => 1]))
        ->assertOk()->assertHeader('Content-Disposition', 'inline; filename="jadwal-induk-mi-'.now('Asia/Makassar')->format('Ymd').'.pdf"');

    $html = view('pdf.timetable-master', [
        'kop' => app(Letterhead::class)->forUnit($this->unit),
        'title' => 'x', 'heading' => 'Jadwal Pelajaran Induk', 'subtitle' => 's',
        'data' => app(LessonScheduleExport::class)->build($this->unit, $this->year->id),
        'signNip' => '197001012000031001',
    ])->render();
    expect($html)->toContain('Ibu Kepala')->toContain('NIP. 197001012000031001')->toContain('Rekap Beban Mengajar');

    $response = $this->actingAs($this->admin)->get(route('admin.lesson-schedules.master', ['unit' => $this->unit->id, 'export' => 'excel']))->assertOk();
    $path = $response->baseResponse->getFile()->getPathname();
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        $sheets[$sheet->getName()] = $rows;
    }
    $reader->close();

    expect(array_keys($sheets))->toBe(['Matriks', 'Rekap Beban'])
        ->and(collect($sheets['Rekap Beban'])->last())->toContain(4);
});

test('nama berawalan = dinetralkan di Excel', function (): void {
    $this->budi->update(['name' => '=HYPERLINK("x")']);
    $response = $this->actingAs($this->admin)->get(route('admin.lesson-schedules.master', ['unit' => $this->unit->id, 'export' => 'excel']))->assertOk();
    $reader = new Reader;
    $reader->open($response->baseResponse->getFile()->getPathname());
    $values = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            array_push($values, ...$row->toArray());
        }
    }
    $reader->close();

    expect(collect($values)->filter(fn ($v): bool => is_string($v) && str_starts_with($v, '='))->all())->toBe([]);
});
