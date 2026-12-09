<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Enums\SettingKey;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\JpRate;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\PayrollSlip;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\TeachingSession;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\TeachingSessionService;
use App\Services\Features\FeatureFlags;
use App\Services\Settings\SettingsRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->admin);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->year = AcademicYear::factory()->active()->create();
    $this->classA = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-A']);
    $this->classB = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-B']);
    $this->mtk = Subject::factory()->for($this->unit)->create(['code' => 'MTK', 'name' => 'Matematika']);
    $this->jp1 = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 1', 'starts_at' => '07:30', 'ends_at' => '08:05', 'sort_order' => 1]);
    $this->jp2 = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 2', 'starts_at' => '08:05', 'ends_at' => '08:40', 'sort_order' => 2]);

    $teacher = function (string $name): User {
        $u = User::factory()->create(['name' => $name, 'is_active' => true]);
        $u->assignRole(RoleEnum::Teacher->value);
        StaffProfile::query()->create(['user_id' => $u->id, 'unit_id' => $this->unit->id, 'position' => 'Guru', 'base_salary' => 0, 'allowance' => 0, 'hourly_rate' => 20_000]);

        return $u;
    };
    $this->ani = $teacher('Ani');     // mengajar JP1 di 1-A
    $this->budi = $teacher('Budi');   // mengajar JP2 di 1-B (bebas di JP1)
    $this->citra = $teacher('Citra'); // mengajar JP1 di 1-B (bentrok dengan JP1)

    $this->date = CarbonImmutable::now('Asia/Makassar')->addDay()->startOfDay();
    $day = $this->date->dayOfWeekIso;
    $cell = fn (Classroom $c, LessonPeriod $p, User $t): LessonSchedule => LessonSchedule::query()->create([
        'classroom_id' => $c->id, 'weekday' => $day, 'lesson_period_id' => $p->id, 'subject_id' => $this->mtk->id, 'teacher_id' => $t->id,
    ]);
    $this->cellAni = $cell($this->classA, $this->jp1, $this->ani);
    $this->cellBudi = $cell($this->classB, $this->jp2, $this->budi);
    $this->cellCitra = $cell($this->classB, $this->jp1, $this->citra);
    $this->svc = app(TeachingSessionService::class);
});

test('admin mencatat hadir dan tidak hadir per JP, tanpa izin ditolak', function (): void {
    $d = $this->date->toDateString();
    $this->actingAs($this->admin)->post(route('admin.teaching-sessions.record'), ['cell_id' => $this->cellAni->id, 'teacher_id' => $this->ani->id, 'date' => $d, 'status' => 'taught'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.teaching-sessions.record'), ['cell_id' => $this->cellBudi->id, 'teacher_id' => $this->budi->id, 'date' => $d, 'status' => 'absent'])->assertSessionHasNoErrors();
    expect(TeachingSession::query()->where('original_teacher_id', $this->ani->id)->sole()->actual_teacher_id)->toBe($this->ani->id)
        ->and(TeachingSession::query()->where('original_teacher_id', $this->budi->id)->sole()->actual_teacher_id)->toBeNull();

    $this->actingAs($this->admin)->get(route('admin.teaching-sessions.index', ['unit' => $this->unit->id, 'date' => $d]))->assertOk();
    $this->actingAs($this->ani)->get(route('admin.teaching-sessions.index'))->assertForbidden();
    $this->actingAs($this->admin)->post(route('admin.teaching-sessions.record'), ['cell_id' => $this->cellAni->id, 'teacher_id' => $this->budi->id, 'date' => $d, 'status' => 'taught'])->assertSessionHasErrors('cell');
});

test('pengganti ditetapkan admin: honor dihitung sekali untuk pengganti dan bentrok ditolak', function (): void {
    $d = $this->date->toDateString();
    $this->actingAs($this->admin)->post(route('admin.teaching-sessions.substitute'), ['cell_id' => $this->cellAni->id, 'teacher_id' => $this->ani->id, 'substitute_id' => $this->citra->id, 'date' => $d])
        ->assertSessionHasErrors('substitute_id');
    expect(TeachingSession::query()->count())->toBe(0);

    $this->actingAs($this->admin)->post(route('admin.teaching-sessions.substitute'), ['cell_id' => $this->cellAni->id, 'teacher_id' => $this->ani->id, 'substitute_id' => $this->budi->id, 'date' => $d])->assertSessionHasNoErrors();
    $counts = $this->svc->taughtCounts($this->date);
    expect($counts[$this->budi->id] ?? 0)->toBe(1)->and($counts[$this->ani->id] ?? 0)->toBe(0);
    expect($this->svc->conflictFor($this->budi, $this->date, $this->jp1))->not->toBeNull();
});

test('lepas JP memberi tahu guru bebas saja, ambil JP hanya berhasil satu kali, pelepas diberi tahu', function (): void {
    $d = $this->date->toDateString();
    $this->actingAs($this->ani)->post(route('admin.teaching-sessions.release'), ['cell_id' => $this->cellAni->id, 'date' => $d, 'note' => 'Sakit'])->assertSessionHasNoErrors();
    $session = TeachingSession::query()->sole();
    expect($session->status)->toBe('open');
    expect($this->budi->notifications()->count())->toBe(1);
    expect($this->citra->notifications()->count())->toBe(0);
    expect($this->ani->notifications()->count())->toBe(0);

    $this->actingAs($this->citra)->post(route('admin.teaching-sessions.claim', $session))->assertSessionHasErrors('session');
    $this->actingAs($this->budi)->post(route('admin.teaching-sessions.claim', $session))->assertSessionHasNoErrors();
    expect($session->fresh()->actual_teacher_id)->toBe($this->budi->id)->and($session->fresh()->status)->toBe('substituted');
    expect($this->ani->notifications()->count())->toBe(1);

    $other = User::factory()->create(['is_active' => true]);
    $other->assignRole(RoleEnum::Teacher->value);
    StaffProfile::query()->create(['user_id' => $other->id, 'unit_id' => $this->unit->id, 'position' => 'Guru', 'base_salary' => 0, 'allowance' => 0, 'hourly_rate' => 0]);
    $this->actingAs($other)->post(route('admin.teaching-sessions.claim', $session))->assertSessionHasErrors('session');
    $this->actingAs($this->ani)->delete(route('admin.teaching-sessions.withdraw', $session))->assertSessionHasErrors('session');
    expect(TeachingSession::query()->count())->toBe(1);
});

test('pelepas bisa menarik kembali selama terbuka; JP lewat dan JP milik orang lain tidak bisa dilepas', function (): void {
    $d = $this->date->toDateString();
    $this->actingAs($this->ani)->post(route('admin.teaching-sessions.release'), ['cell_id' => $this->cellAni->id, 'date' => $d])->assertSessionHasNoErrors();
    $session = TeachingSession::query()->sole();
    $this->actingAs($this->budi)->delete(route('admin.teaching-sessions.withdraw', $session))->assertSessionHasErrors('session');
    $this->actingAs($this->ani)->delete(route('admin.teaching-sessions.withdraw', $session))->assertSessionHasNoErrors();
    expect(TeachingSession::query()->count())->toBe(0);

    $this->actingAs($this->budi)->post(route('admin.teaching-sessions.release'), ['cell_id' => $this->cellAni->id, 'date' => $d])->assertSessionHasErrors('cell');
    $past = $this->date->subDays(7)->toDateString();
    $this->actingAs($this->ani)->post(route('admin.teaching-sessions.release'), ['cell_id' => $this->cellAni->id, 'date' => $past])->assertSessionHasErrors('date');
    $this->actingAs($this->ani)->get(route('admin.teaching-sessions.mine'))->assertOk();
});

test('tandai semua hadir mengisi JP yang belum dicatat saja', function (): void {
    $d = $this->date->toDateString();
    $this->actingAs($this->admin)->post(route('admin.teaching-sessions.record'), ['cell_id' => $this->cellAni->id, 'teacher_id' => $this->ani->id, 'date' => $d, 'status' => 'absent']);
    $this->actingAs($this->admin)->post(route('admin.teaching-sessions.mark-all'), ['unit_id' => $this->unit->id, 'date' => $d])->assertSessionHasNoErrors();
    expect(TeachingSession::query()->count())->toBe(3)
        ->and(TeachingSession::query()->where('original_teacher_id', $this->ani->id)->sole()->status)->toBe('absent');
});

test('dasar honor presensi: draf gaji memakai JP yang benar-benar diajar dan pengganti dibayar', function (): void {
    $d = $this->date->toDateString();
    $month = $this->date->format('Y-m');
    $this->actingAs($this->admin)->post(route('admin.payroll.honor-basis'), ['basis' => 'presence'])->assertSessionHasNoErrors();
    expect(app(SettingsRepository::class)->get(SettingKey::PayrollHonorBasis))->toBe('presence');

    $this->actingAs($this->admin)->post(route('admin.teaching-sessions.record'), ['cell_id' => $this->cellBudi->id, 'teacher_id' => $this->budi->id, 'date' => $d, 'status' => 'taught']);
    $this->actingAs($this->admin)->post(route('admin.teaching-sessions.substitute'), ['cell_id' => $this->cellAni->id, 'teacher_id' => $this->ani->id, 'substitute_id' => $this->budi->id, 'date' => $d]);

    $this->actingAs($this->admin)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => $month])->assertSessionHasNoErrors();
    $budi = PayrollSlip::query()->where('staff_profile_id', $this->budi->staffProfile->id)->sole();
    $ani = PayrollSlip::query()->where('staff_profile_id', $this->ani->staffProfile->id)->sole();
    expect($budi->teaching_hours)->toBe(2)->and($budi->teaching_hours_source)->toBe('presence')->and($budi->teachingPay())->toBe(40_000)
        ->and($ani->teaching_hours)->toBe(0);

    $this->actingAs($this->admin)->delete(route('admin.teaching-sessions.clear', TeachingSession::query()->where('original_teacher_id', $this->ani->id)->sole()))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.payroll.refresh-hours'), ['unit_id' => $this->unit->id, 'month' => $month])->assertSessionHasNoErrors();
    expect($budi->fresh()->teaching_hours)->toBe(1);
    $this->actingAs($this->admin)->get(route('admin.payroll.index', ['unit' => $this->unit->id, 'month' => $month]))->assertOk();
});

test('master tarif JP: buat, terapkan massal ke pegawai terpilih, slip lama tidak berubah', function (): void {
    $this->actingAs($this->admin)->post(route('admin.jp-rates.store'), ['name' => 'Guru Tetap', 'amount' => 35_000, 'unit_id' => null, 'is_active' => true])->assertSessionHasNoErrors();
    $rate = JpRate::query()->sole();
    $this->actingAs($this->admin)->post(route('admin.jp-rates.store'), ['name' => 'Guru Tetap', 'amount' => 1, 'unit_id' => null, 'is_active' => true])->assertSessionHasErrors('name');

    $this->actingAs($this->admin)->post(route('admin.jp-rates.apply'), ['jp_rate_id' => $rate->id, 'staff_ids' => [$this->ani->staffProfile->id, $this->budi->staffProfile->id]])->assertSessionHasNoErrors();
    expect($this->ani->staffProfile->fresh()->hourly_rate)->toBe(35_000)->and($this->budi->staffProfile->fresh()->hourly_rate)->toBe(35_000)
        ->and($this->citra->staffProfile->fresh()->hourly_rate)->toBe(20_000);

    $otherUnit = Unit::factory()->create(['code' => 'RA']);
    $this->actingAs($this->admin)->put(route('admin.jp-rates.update', $rate), ['name' => 'Guru Tetap', 'amount' => 35_000, 'unit_id' => $otherUnit->id, 'is_active' => true]);
    $this->actingAs($this->admin)->post(route('admin.jp-rates.apply'), ['jp_rate_id' => $rate->id, 'staff_ids' => [$this->citra->staffProfile->id]])->assertSessionHasErrors('staff_ids');
    $this->actingAs($this->admin)->get(route('admin.jp-rates.index'))->assertOk();
    $this->actingAs($this->ani)->get(route('admin.jp-rates.index'))->assertForbidden();
});

test('hapus tarif JP tidak mengubah tarif pegawai yang sudah diterapkan', function (): void {
    $this->actingAs($this->admin)->post(route('admin.jp-rates.store'), ['name' => 'Sementara', 'amount' => 50_000, 'unit_id' => null, 'is_active' => true])->assertSessionHasNoErrors();
    $rate = JpRate::query()->sole();
    $this->actingAs($this->admin)->post(route('admin.jp-rates.apply'), ['jp_rate_id' => $rate->id, 'staff_ids' => [$this->ani->staffProfile->id]])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->delete(route('admin.jp-rates.destroy', $rate))->assertSessionHasNoErrors();
    expect(JpRate::query()->count())->toBe(0)->and($this->ani->staffProfile->fresh()->hourly_rate)->toBe(50_000);
    $again = JpRate::query()->create(['name' => 'Lain', 'amount' => 1, 'is_active' => true]);
    $this->actingAs($this->ani)->delete(route('admin.jp-rates.destroy', $again))->assertForbidden();
});
