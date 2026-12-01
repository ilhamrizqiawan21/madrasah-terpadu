<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\LessonScheduleTeacher;
use App\Models\PayrollSlip;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\TeachingLoadService;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->treasurer);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->year = AcademicYear::factory()->active()->create(['starts_on' => now()->subMonths(2)->toDateString(), 'ends_on' => now()->addMonths(3)->toDateString()]);
    $this->a = Classroom::factory()->for($this->unit)->for($this->year)->create(['grade' => '1', 'name' => '1-A']);
    $this->b = Classroom::factory()->for($this->unit)->for($this->year)->create(['grade' => '1', 'name' => '1-B']);
    $this->mtk = Subject::factory()->for($this->unit)->create(['code' => 'MTK', 'name' => 'Matematika']);
    $this->ipa = Subject::factory()->for($this->unit)->create(['code' => 'IPA', 'name' => 'IPA']);
    $this->budi = User::factory()->create(['name' => 'Pak Budi', 'is_active' => true]);
    $this->siti = User::factory()->create(['name' => 'Bu Siti', 'is_active' => true]);
    foreach ([$this->budi, $this->siti] as $u) {
        StaffProfile::query()->create(['user_id' => $u->id, 'unit_id' => $this->unit->id, 'position' => 'Guru', 'base_salary' => 1_000_000, 'allowance' => 0, 'hourly_rate' => 20_000]);
    }
    $p1 = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 1', 'starts_at' => '07:30', 'ends_at' => '08:05', 'sort_order' => 1]);
    $p2 = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 2', 'starts_at' => '08:05', 'ends_at' => '08:40', 'sort_order' => 2]);
    $cell = fn (Classroom $c, int $day, LessonPeriod $p) => LessonSchedule::query()->create(['classroom_id' => $c->id, 'weekday' => $day, 'lesson_period_id' => $p->id, 'subject_id' => $this->mtk->id, 'teacher_id' => $this->budi->id]);
    $cell($this->a, 1, $p1);
    $cell($this->a, 2, $p1);
    $team = $cell($this->b, 1, $p2);
    LessonScheduleTeacher::query()->create(['lesson_schedule_id' => $team->id, 'user_id' => $this->siti->id, 'weekday' => 1, 'lesson_period_id' => $p2->id]);
    // IPA 1-A untuk Bu Siti belum dijadwalkan: dipakai target JP penugasan.
    TeachingAssignment::factory()->create(['user_id' => $this->siti->id, 'subject_id' => $this->ipa->id, 'classroom_id' => $this->a->id, 'academic_year_id' => $this->year->id, 'periods_per_week' => 4]);
});

test('beban mengajar: JP terjadwal per mapel-kelas, team teaching untuk tiap guru, target bila belum dijadwalkan', function (): void {
    $loads = collect(app(TeachingLoadService::class)->build($this->unit->id, $this->year->id))->keyBy('teacher');

    expect($loads['Pak Budi'])->toMatchArray(['subjects' => 1, 'classes' => 2, 'jp' => 3])
        ->and($loads['Bu Siti'])->toMatchArray(['subjects' => 2, 'classes' => 2, 'jp' => 5])
        ->and(collect($loads['Bu Siti']['rows'])->firstWhere('subject', 'IPA'))->toMatchArray(['scheduled' => 0, 'target' => 4, 'jp' => 4]);
});

test('halaman beban mengajar bisa difilter per guru; bendahara boleh, guru biasa tidak', function (): void {
    $this->actingAs($this->treasurer)->get(route('admin.teaching-loads.index', ['teacher_id' => $this->siti->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/academic/teaching-loads')
            ->has('teachers', 2)
            ->has('loads', 1)
            ->where('loads.0.teacher', 'Bu Siti')
            ->where('loads.0.jp', 5)
            ->where('totals.jp', 8));
    $this->get(route('admin.teaching-loads.export'))->assertOk()->assertDownload();

    $guru = User::factory()->create();
    $guru->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($guru)->get(route('admin.teaching-loads.index'))->assertForbidden();
});

test('draf gaji mengambil JP/minggu dari jadwal; Ambil JP memperbarui draf yang sudah ada', function (): void {
    $month = now('Asia/Makassar')->format('Y-m');
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => $month])->assertSessionHasNoErrors();

    $budi = PayrollSlip::query()->whereHas('staff', fn ($q) => $q->where('user_id', $this->budi->id))->sole();
    expect($budi->teaching_hours)->toBe(3)->and($budi->teachingPay())->toBe(60_000);

    $budi->update(['teaching_hours' => 1]);
    $this->post(route('admin.payroll.refresh-hours'), ['unit_id' => $this->unit->id, 'month' => $month])->assertSessionHasNoErrors();
    expect($budi->fresh()->teaching_hours)->toBe(3);
});

test('JP guru yang mengajar di unit lain ikut dihitung di slip unit profilnya', function (): void {
    $ra = Unit::factory()->create(['code' => 'RA']);
    $aminah = User::factory()->create(['name' => 'Ustzh. Aminah', 'is_active' => true]);
    StaffProfile::query()->create(['user_id' => $aminah->id, 'unit_id' => $ra->id, 'position' => 'Guru', 'base_salary' => 500_000, 'allowance' => 0, 'hourly_rate' => 15_000]);
    TeachingAssignment::factory()->create(['user_id' => $aminah->id, 'subject_id' => $this->ipa->id, 'classroom_id' => $this->b->id, 'academic_year_id' => $this->year->id, 'periods_per_week' => 6]);

    $month = now('Asia/Makassar')->format('Y-m');
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $ra->id, 'month' => $month])->assertSessionHasNoErrors();

    $slip = PayrollSlip::query()->whereHas('staff', fn ($q) => $q->where('user_id', $aminah->id))->sole();
    expect($slip->unit_id)->toBe($ra->id)
        ->and($slip->teaching_hours)->toBe(6)
        ->and($slip->teaching_hours_source)->toBe(PayrollSlip::HOURS_SCHEDULE);

    $this->get(route('admin.payroll.index', ['unit' => $ra->id, 'month' => $month]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.schedule_jp', 6)
            ->where('rows.0.schedule_units', [['unit' => 'MI', 'jp' => 6]])
            ->where('rows.0.warnings', []));
});

test('guru yang dicabut dari jadwal tidak terus dibayar JP lama; JP manual tetap disalin dengan peringatan', function (): void {
    $staffBudi = StaffProfile::query()->where('user_id', $this->budi->id)->sole();
    $admin = User::factory()->create(['is_active' => true]);
    $staffAdmin = StaffProfile::query()->create(['user_id' => $admin->id, 'unit_id' => $this->unit->id, 'position' => 'TU', 'base_salary' => 800_000, 'allowance' => 0, 'hourly_rate' => 10_000]);
    $last = now('Asia/Makassar')->subMonthNoOverflow()->startOfMonth();
    foreach ([[$staffBudi, 3, PayrollSlip::HOURS_SCHEDULE], [$staffAdmin, 4, PayrollSlip::HOURS_MANUAL]] as [$staff, $hours, $source]) {
        PayrollSlip::query()->create(['unit_id' => $this->unit->id, 'staff_profile_id' => $staff->id, 'period' => $last->toDateString(),
            'base_salary' => 0, 'allowance' => 0, 'teaching_hours' => $hours, 'teaching_hours_source' => $source, 'hourly_rate' => 10_000,
            'bonus' => 0, 'attendance_deduction' => 0, 'loan_deduction' => 0, 'other_deduction' => 0, 'status' => PayrollSlip::PAID, 'recorded_by' => $this->treasurer->id]);
    }
    // Pak Budi dikeluarkan dari jadwal.
    LessonSchedule::query()->where('teacher_id', $this->budi->id)->delete();

    $month = now('Asia/Makassar')->format('Y-m');
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => $month])->assertSessionHasNoErrors();

    $current = fn (StaffProfile $s) => PayrollSlip::query()->where('staff_profile_id', $s->id)->where('status', PayrollSlip::DRAFT)->sole();
    expect($current($staffBudi)->teaching_hours)->toBe(0)
        ->and($current($staffAdmin)->teaching_hours)->toBe(4)
        ->and($current($staffAdmin)->teaching_hours_source)->toBe(PayrollSlip::HOURS_PREVIOUS);

    $this->get(route('admin.payroll.index', ['unit' => $this->unit->id, 'month' => $month]))
        ->assertInertia(fn (Assert $page) => $page->where('rows', fn ($rows) => collect($rows)->firstWhere('staff_id', $staffAdmin->id)['warnings']
            === ['JP disalin dari slip bulan lalu; tidak ada di jadwal mengajar.']));
});

test('peringatan tarif per JP kosong dan JP slip yang berbeda dengan jadwal; ubah manual tercatat sebagai manual', function (): void {
    StaffProfile::query()->where('user_id', $this->siti->id)->update(['hourly_rate' => 0]);
    $month = now('Asia/Makassar')->format('Y-m');
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => $month])->assertSessionHasNoErrors();

    $budi = PayrollSlip::query()->whereHas('staff', fn ($q) => $q->where('user_id', $this->budi->id))->sole();
    $this->put(route('admin.payroll.update', $budi), [...$budi->only(['base_salary', 'allowance', 'hourly_rate', 'bonus', 'attendance_deduction', 'loan_deduction', 'other_deduction']), 'teaching_hours' => 5])
        ->assertSessionHasNoErrors();
    expect($budi->fresh()->teaching_hours_source)->toBe(PayrollSlip::HOURS_MANUAL);

    $this->get(route('admin.payroll.index', ['unit' => $this->unit->id, 'month' => $month]))
        ->assertInertia(fn (Assert $page) => $page->where('rows', function ($rows): bool {
            $byName = collect($rows)->keyBy('name');

            return $byName['Bu Siti']['warnings'] === ['Mengajar 5 JP/minggu tetapi tarif per JP masih Rp 0.']
                && $byName['Pak Budi']['warnings'] === ['JP di slip 5, jadwal 3 JP/minggu.'];
        }));
});
