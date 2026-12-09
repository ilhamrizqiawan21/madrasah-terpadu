<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\AllowanceType;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\PayrollSlip;
use App\Models\StaffAllowance;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\AllowanceService;
use App\Services\Features\FeatureFlags;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->treasurer);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->month = now('Asia/Makassar')->format('Y-m');
    $year = AcademicYear::factory()->active()->create(['starts_on' => now()->subMonths(2)->toDateString(), 'ends_on' => now()->addMonths(3)->toDateString()]);
    $class = Classroom::factory()->for($this->unit)->for($year)->create(['grade' => '1', 'name' => '1-A']);
    $subject = Subject::factory()->for($this->unit)->create(['code' => 'MTK', 'name' => 'Matematika']);
    $this->budi = User::factory()->create(['name' => 'Pak Budi', 'is_active' => true]);
    $this->profile = StaffProfile::query()->create(['user_id' => $this->budi->id, 'unit_id' => $this->unit->id, 'position' => 'Guru', 'base_salary' => 1_000_000, 'allowance' => 0, 'hourly_rate' => 0]);
    $period = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 1', 'starts_at' => '07:30', 'ends_at' => '08:05', 'sort_order' => 1]);
    foreach ([1, 2, 3] as $day) {
        LessonSchedule::query()->create(['classroom_id' => $class->id, 'weekday' => $day, 'lesson_period_id' => $period->id, 'subject_id' => $subject->id, 'teacher_id' => $this->budi->id]);
    }
    $this->type = AllowanceType::query()->create(['name' => 'Wali Kelas', 'default_amount' => 300_000, 'source' => 'manual', 'unit_id' => null, 'is_active' => true]);
    app(AllowanceService::class)->syncChecklist($this->profile, [$this->type->id], $this->treasurer);
    $this->index = fn () => $this->actingAs($this->treasurer)->get(route('admin.payroll.index', ['unit' => $this->unit->id, 'month' => $this->month]));
});

test('dialog slip baru terisi dari dasar honor aktif dan tunjangan master', function (): void {
    ($this->index)()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.defaults.teaching_hours', 3)
        ->where('rows.0.defaults.hours_source', 'schedule')
        ->where('rows.0.defaults.allowance', 300_000)
        ->where('rows.0.defaults.allowance_lines.0.name', 'Wali Kelas'));
});

test('menyimpan slip dari dialog menyimpan rincian tunjangan dan sumber JP dari server', function (): void {
    $this->actingAs($this->treasurer)->post(route('admin.payroll.store'), [
        'staff_profile_id' => $this->profile->id, 'month' => $this->month, 'base_salary' => 1_000_000, 'allowance' => 300_000,
        'teaching_hours' => 3, 'hourly_rate' => 10_000, 'bonus' => 0, 'attendance_deduction' => 0, 'loan_deduction' => 0, 'other_deduction' => 0,
        'allowance_lines' => [['name' => 'Palsu', 'amount' => 999_999_999]],
    ])->assertSessionHasNoErrors();

    $slip = PayrollSlip::query()->sole();
    expect($slip->allowanceLines()->get()->map->only(['name', 'amount'])->all())->toBe([['name' => 'Wali Kelas', 'amount' => 300_000]])
        ->and($slip->teaching_hours_source)->toBe(PayrollSlip::HOURS_SCHEDULE);
});

test('siapkan gaji membuat draf lengkap lalu memperbarui draf yang basi, dan kedua kali tidak mengubah apa pun', function (): void {
    $this->profile->update(['hourly_rate' => 10_000]);
    $this->actingAs($this->treasurer)->post(route('admin.payroll.prepare'), ['unit_id' => $this->unit->id, 'month' => $this->month])->assertSessionHasNoErrors();

    $slip = PayrollSlip::query()->sole();
    expect($slip->teaching_hours)->toBe(3)->and($slip->allowance)->toBe(300_000)->and($slip->net())->toBe(1_000_000 + 300_000 + 30_000);

    // Master berubah: draf menjadi basi lalu diperbarui oleh "Siapkan gaji".
    $this->type->update(['default_amount' => 450_000]);
    ($this->index)()->assertInertia(fn (Assert $page) => $page->where('readiness.0.key', 'stale'));
    $this->actingAs($this->treasurer)->post(route('admin.payroll.prepare'), ['unit_id' => $this->unit->id, 'month' => $this->month])->assertSessionHasNoErrors();
    expect($slip->refresh()->allowance)->toBe(450_000);

    ($this->index)()->assertInertia(fn (Assert $page) => $page->where('readiness', []));
});

test('panel kesiapan memperingatkan tarif Rp 0 dan presensi tanpa JP tercatat', function (): void {
    ($this->index)()->assertInertia(fn (Assert $page) => $page
        ->where('readiness.0.key', 'no_rate')->where('readiness.1.key', 'missing'));

    // Jadwal mengajar kosong: tidak ada JP yang bisa dicatat otomatis (ADR-077).
    LessonSchedule::query()->delete();
    app(SettingsRepository::class)->setMany(['payroll.honor_basis' => 'presence'], $this->treasurer);
    ($this->index)()->assertInertia(fn (Assert $page) => $page
        ->where('readiness.0.key', 'presence_empty')->where('readiness.0.action', 'use_schedule'));
});

test('pegawai bergaji tanpa unit muncul di panel kesiapan', function (): void {
    $other = User::factory()->create(['is_active' => true]);
    StaffProfile::query()->create(['user_id' => $other->id, 'unit_id' => null, 'position' => 'Ketua Yayasan', 'base_salary' => 2_000_000, 'allowance' => 0, 'hourly_rate' => 0]);
    ($this->index)()->assertInertia(fn (Assert $page) => $page->where('readiness', fn ($items) => collect($items)->contains(fn ($i) => $i['key'] === 'no_unit')));
    expect(StaffAllowance::query()->count())->toBe(1);
});
