<?php

declare(strict_types=1);

use App\Enums\AttendanceDecider;
use App\Enums\AttendanceStatus;
use App\Enums\Feature;
use App\Enums\HabitAspect;
use App\Enums\InvoiceStatus;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\AttendanceDay;
use App\Models\ClassCleanlinessScore;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\HabitItem;
use App\Models\HabitLog;
use App\Models\Invoice;
use App\Models\SchoolHoliday;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Behavior\CleanlinessService;
use App\Services\Dashboard\FoundationDashboardService;
use App\Services\Dashboard\StaffDashboardService;
use App\Services\Features\FeatureFlags;
use App\Services\Habits\HabitRecapService;
use App\Services\Reports\CanteenReportService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('isi saldo tunai yang dibatalkan tidak dihitung di Dasbor Staf, Dasbor Yayasan, dan Laporan Kantin', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-28 11:00', 'Asia/Makassar'));

    $unit = Unit::factory()->create(['code' => 'MI']);
    $student = Student::factory()->for($unit)->create();

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([
        Feature::Wallet->value => true,
        Feature::Billing->value => true,
        Feature::Attendance->value => true,
    ], $admin);

    $walletService = app(WalletService::class);
    $cancelledEntry = $walletService->topUp($student, 50_000, 'topup-cash:'.Str::uuid(), $admin);
    $walletService->cancelCashTopUp($cancelledEntry, $admin, 'Salah nominal');
    $walletService->topUp($student, 20_000, 'topup-cash:'.Str::uuid(), $admin);

    $staffFinance = app(StaffDashboardService::class)->finance($unit, null, true, true, true);
    expect($staffFinance['wallet']['topup_today'])->toBe(20_000)
        ->and($staffFinance['wallet']['topup_month'])->toBe(20_000);

    $canteenReport = app(CanteenReportService::class)->build($unit, '2026-11-28', '2026-11-28');
    expect($canteenReport['summary']['topup_cash'])->toBe(20_000);

    $foundation = app(FoundationDashboardService::class)->build($unit, 'rentang', '2026-11-01', '2026-11-30');
    expect($foundation['cash_in']['topups'])->toBe(20_000);
    $recentKeys = array_column($foundation['recent_cash'], 'key');
    expect($recentKeys)->not->toContain('topup-'.$cancelledEntry->id);
});

test('rentang tanggal kolom date ikut menghitung hari terakhir bulan di Dasbor Yayasan, Kebersihan, dan Mutabaah', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00', 'Asia/Makassar'));

    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create();
    $student = Student::factory()->for($unit)->create();
    Enrollment::factory()->create([
        'student_id' => $student->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
    ]);
    $user = User::factory()->create();
    $user->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => true], $user);

    // 1. Tagihan jatuh tempo tepat di hari terakhir bulan (2026-11-30)
    $feeType = FeeType::factory()->for($unit)->create();
    Invoice::factory()->create([
        'student_id' => $student->id,
        'fee_type_id' => $feeType->id,
        'amount' => 150_000,
        'adjustment_total' => 0,
        'paid_total' => 0,
        'due_date' => '2026-11-30',
        'status' => InvoiceStatus::Unpaid,
    ]);

    $foundation = app(FoundationDashboardService::class)->build($unit, 'rentang', '2026-11-01', '2026-11-30');
    expect($foundation['receivables']['due_in_period'])->toBe(150_000);

    // 2. Skor kebersihan kelas tepat di hari terakhir bulan (2026-11-30)
    ClassCleanlinessScore::query()->create([
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
        'scored_on' => '2026-11-30',
        'floor' => 20,
        'trash' => 20,
        'shelf' => 20,
        'arrangement' => 20,
        'total' => 80,
        'recorded_by' => $user->id,
    ]);

    $ranking = app(CleanlinessService::class)->ranking('2026-11', [$classroom->id]);
    expect($ranking)->toHaveCount(1)
        ->and($ranking[0]['days'])->toBe(1)
        ->and($ranking[0]['average'])->toBe(80.0);

    // 3. Rekap mutabaah & hari libur tepat di hari terakhir periode (2026-11-30)
    $habit = HabitItem::query()->create([
        'unit_id' => $unit->id,
        'name' => 'Sholat Dhuha',
        'aspect' => HabitAspect::Spiritual,
        'is_active' => true,
        'sort_order' => 1,
    ]);
    HabitLog::query()->create([
        'student_id' => $student->id,
        'habit_item_id' => $habit->id,
        'log_date' => '2026-11-30',
        'done' => true,
        'submitted_by' => $user->id,
        'submitted_at' => now(),
        'verification' => 'verified',
        'verified_by' => $user->id,
        'verified_at' => now(),
    ]);
    SchoolHoliday::query()->create([
        'unit_id' => $unit->id,
        'holiday_date' => '2026-11-30',
        'title' => 'Libur Akhir Bulan',
        'is_day_off' => true,
        'created_by' => $user->id,
    ]);

    $recap = app(HabitRecapService::class)->recapForClassroom($classroom, 'month', '2026-11');
    expect($recap['effective_days'])->toBe(29)
        ->and($recap['rows'][0]['spiritual_verified'])->toBe(1);
});

test('siswa terhapus tidak masuk agregat saldo dompet, piutang berjalan, dan presensi hari ini', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-28 09:00', 'Asia/Makassar'));

    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $activeStudent = Student::factory()->for($unit)->create();
    $deletedStudent = Student::factory()->for($unit)->create();

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([
        Feature::Wallet->value => true,
        Feature::Billing->value => true,
        Feature::Attendance->value => true,
    ], $admin);

    $walletService = app(WalletService::class);
    $walletService->topUp($activeStudent, 30_000, 'topup-cash:'.Str::uuid(), $admin);
    $walletService->topUp($deletedStudent, 45_000, 'topup-cash:'.Str::uuid(), $admin);

    $feeType = FeeType::factory()->for($unit)->create();
    Invoice::factory()->create([
        'student_id' => $activeStudent->id,
        'fee_type_id' => $feeType->id,
        'amount' => 100_000,
        'adjustment_total' => 0,
        'paid_total' => 0,
        'due_date' => '2026-11-20',
        'status' => InvoiceStatus::Unpaid,
    ]);
    Invoice::factory()->create([
        'student_id' => $deletedStudent->id,
        'fee_type_id' => $feeType->id,
        'amount' => 250_000,
        'adjustment_total' => 0,
        'paid_total' => 0,
        'due_date' => '2026-11-20',
        'status' => InvoiceStatus::Unpaid,
    ]);
    $otherFeeType = FeeType::factory()->for($unit)->create();
    Invoice::factory()->create([
        'student_id' => $deletedStudent->id,
        'fee_type_id' => $otherFeeType->id,
        'amount' => 75_000,
        'adjustment_total' => 0,
        'paid_total' => 75_000,
        'due_date' => '2026-11-20',
        'status' => InvoiceStatus::Paid,
    ]);

    foreach ([$activeStudent, $deletedStudent] as $s) {
        AttendanceDay::query()->create([
            'student_id' => $s->id,
            'school_date' => '2026-11-28',
            'status' => AttendanceStatus::Present,
            'decided_by' => AttendanceDecider::Manual,
        ]);
    }

    $deletedStudent->delete();

    $staffService = app(StaffDashboardService::class);
    $staffFinance = $staffService->finance($unit, $year->id, true, true, true);
    $unitComparison = $staffService->unitComparison($year->id);
    expect($staffFinance['wallet']['total_balance'])->toBe(30_000)
        ->and($staffFinance['receivables']['total'])->toBe(100_000)
        ->and($unitComparison[0]['students'])->toBe(1)
        ->and($unitComparison[0]['present'])->toBe(1);

    $foundation = app(FoundationDashboardService::class)->build($unit, 'rentang', '2026-11-01', '2026-11-30');
    expect($foundation['wallet_flow']['balance'])->toBe(30_000)
        ->and($foundation['receivables']['total'])->toBe(100_000)
        ->and($foundation['receivables']['due_in_period'])->toBe(425_000)
        ->and($foundation['receivables']['paid_in_period'])->toBe(75_000)
        ->and($foundation['top_arrears'])->toHaveCount(1)
        ->and($foundation['top_arrears'][0]['student_id'])->toBe($activeStudent->id)
        ->and($foundation['attendance'][0]['present'])->toBe(1);

    $canteenReport = app(CanteenReportService::class)->build($unit, '2026-11-28', '2026-11-28');
    expect($canteenReport['summary']['floating_balance'])->toBe(30_000);
});
