<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\AllowanceType;
use App\Models\Classroom;
use App\Models\JpRate;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\PayrollSlip;
use App\Models\SchoolHoliday;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\TeachingSession;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\TeachingSessionService;
use App\Services\Accounting\AllowanceService;
use App\Services\Accounting\JpRateService;
use App\Services\Accounting\PayrollService;
use App\Services\Features\FeatureFlags;
use App\Services\Settings\SettingsRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', 'Asia/Makassar'));
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->treasurer);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->period = CarbonImmutable::parse('2026-12-01', 'Asia/Makassar');
    $year = AcademicYear::factory()->active()->create(['starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
    $class = Classroom::factory()->for($this->unit)->for($year)->create(['grade' => '1', 'name' => '1-A']);
    $subject = Subject::factory()->for($this->unit)->create(['code' => 'MTK', 'name' => 'Matematika']);
    $this->budi = User::factory()->create(['name' => 'Pak Budi', 'is_active' => true]);
    $this->profile = StaffProfile::query()->create([
        'user_id' => $this->budi->id, 'unit_id' => $this->unit->id, 'position' => 'Guru', 'base_salary' => 1_000_000, 'allowance' => 0, 'hourly_rate' => 0,
        'employment_status' => EmploymentStatus::Gtt,
    ]);
    $period = LessonPeriod::query()->create(['unit_id' => $this->unit->id, 'name' => 'JP 1', 'starts_at' => '07:30', 'ends_at' => '08:05', 'sort_order' => 1]);
    foreach ([1, 2, 3] as $day) {
        LessonSchedule::query()->create(['classroom_id' => $class->id, 'weekday' => $day, 'lesson_period_id' => $period->id, 'subject_id' => $subject->id, 'teacher_id' => $this->budi->id]);
    }
    // Hari sekolah yang sudah lewat (1–14 Des) pada Senin–Rabu.
    $this->expectedJp = collect(range(1, 14))->filter(fn (int $d): bool => in_array($this->period->setDay($d)->dayOfWeekIso, [1, 2, 3], true))->count();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

test('JP presensi dicatat otomatis dari jadwal, hari libur dilewati, koreksi absen dipertahankan, dan idempoten', function (): void {
    $service = app(TeachingSessionService::class);

    expect($service->autoRecord($this->period))->toBe($this->expectedJp)
        ->and($service->autoRecord($this->period))->toBe(0)
        ->and($service->taughtCounts($this->period)[$this->budi->id])->toBe($this->expectedJp);

    // Koreksi: satu JP tidak diajar. Pencatatan ulang tidak menimpanya.
    $session = TeachingSession::query()->orderBy('session_date')->first();
    $service->record(LessonSchedule::query()->findOrFail($session->lesson_schedule_id), $this->budi, $session->session_date, TeachingSession::ABSENT, $this->treasurer);
    $service->autoRecord($this->period);
    expect($service->taughtCounts($this->period)[$this->budi->id])->toBe($this->expectedJp - 1);

    // Hari libur sekolah tidak dicatat.
    TeachingSession::query()->delete();
    $monday = collect(range(1, 14))->first(fn (int $d): bool => $this->period->setDay($d)->dayOfWeekIso === 1);
    SchoolHoliday::query()->create(['unit_id' => null, 'holiday_date' => $this->period->setDay($monday)->toDateString(), 'title' => 'Libur', 'is_day_off' => true]);
    expect($service->autoRecord($this->period))->toBe($this->expectedJp - 1);
});

test('dasar honor presensi memakai JP otomatis sehingga draf tidak lagi 0', function (): void {
    app(SettingsRepository::class)->setMany(['payroll.honor_basis' => 'presence'], $this->treasurer);
    JpRate::query()->create(['name' => 'Honor', 'amount' => 10_000, 'unit_id' => null, 'employment_status' => null, 'is_active' => true]);

    app(PayrollService::class)->prepare($this->unit->id, $this->period, $this->treasurer);

    $slip = PayrollSlip::query()->sole();
    expect($slip->teaching_hours)->toBe($this->expectedJp)->and($slip->teaching_hours_source)->toBe(PayrollSlip::HOURS_PRESENCE)
        ->and($slip->hourly_rate)->toBe(10_000);
});

test('tarif JP berlaku otomatis menurut unit dan status; tarif profil didahulukan; yang paling spesifik menang', function (): void {
    $rates = app(JpRateService::class);
    expect($rates->effectiveRates(collect([$this->profile]))[$this->profile->id])->toBe(0);

    JpRate::query()->create(['name' => 'Umum', 'amount' => 9_000, 'unit_id' => null, 'employment_status' => null, 'is_active' => true]);
    JpRate::query()->create(['name' => 'GTT MI', 'amount' => 12_000, 'unit_id' => $this->unit->id, 'employment_status' => 'gtt', 'is_active' => true]);
    JpRate::query()->create(['name' => 'PNS', 'amount' => 30_000, 'unit_id' => null, 'employment_status' => 'pns', 'is_active' => true]);
    expect($rates->effectiveRates(collect([$this->profile]))[$this->profile->id])->toBe(12_000);

    $this->profile->update(['employment_status' => EmploymentStatus::Pty]);
    expect($rates->effectiveRates(collect([$this->profile->refresh()]))[$this->profile->id])->toBe(9_000);

    $this->profile->update(['hourly_rate' => 5_000]);
    expect($rates->effectiveRates(collect([$this->profile->refresh()]))[$this->profile->id])->toBe(5_000);
});

test('mengubah master tarif dan tunjangan menyegarkan draf bulan ini secara otomatis, slip dibayar tidak berubah', function (): void {
    $type = AllowanceType::query()->create(['name' => 'Wali Kelas', 'default_amount' => 300_000, 'source' => 'manual', 'unit_id' => null, 'is_active' => true]);
    app(AllowanceService::class)->syncChecklist($this->profile, [$type->id], $this->treasurer);
    app(PayrollService::class)->prepare($this->unit->id, $this->period, $this->treasurer);
    $slip = PayrollSlip::query()->sole();
    expect($slip->allowance)->toBe(300_000)->and($slip->hourly_rate)->toBe(0);

    // Master tunjangan naik: draf ikut berubah tanpa tombol apa pun.
    app(AllowanceService::class)->saveType(['name' => 'Wali Kelas', 'default_amount' => 450_000, 'source' => 'manual', 'unit_id' => null, 'is_active' => true], $this->treasurer, $type);
    expect($slip->refresh()->allowance)->toBe(450_000);

    // Tarif master baru: draf bertarif 0 langsung mengikuti.
    $this->actingAs($this->treasurer)->post(route('admin.jp-rates.store'), [
        'name' => 'GTT', 'amount' => 11_000, 'unit_id' => $this->unit->id, 'employment_status' => 'gtt', 'is_active' => true,
    ])->assertSessionHasNoErrors();
    expect($slip->refresh()->hourly_rate)->toBe(11_000);

    // Draf yang sudah dibayar dibekukan.
    $slip->update(['status' => PayrollSlip::PAID]);
    app(AllowanceService::class)->saveType(['name' => 'Wali Kelas', 'default_amount' => 999_000, 'source' => 'manual', 'unit_id' => null, 'is_active' => true], $this->treasurer, $type);
    expect($slip->refresh()->allowance)->toBe(450_000);
});

test('perintah teaching-sessions:auto-record berjalan', function (): void {
    $this->artisan('teaching-sessions:auto-record', ['--month' => '2026-12'])->assertSuccessful();
    expect(TeachingSession::query()->count())->toBe($this->expectedJp);
});
