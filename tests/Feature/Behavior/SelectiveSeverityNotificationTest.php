<?php

declare(strict_types=1);

use App\Enums\BehaviorRecordStatus;
use App\Enums\Feature;
use App\Enums\GuardianRelation;
use App\Enums\PointAccount;
use App\Enums\PointCategory;
use App\Enums\PointSeverity;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\DisciplineFollowup;
use App\Models\DisciplineThreshold;
use App\Models\FeatureFlag;
use App\Models\Guardian;
use App\Models\PointRule;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\BehaviorRecordedNotification;
use App\Services\Behavior\BehaviorRecordService;
use App\Services\Behavior\PointLedgerService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    FeatureFlag::query()->updateOrCreate(
        ['key' => Feature::Behavior->value],
        ['enabled' => true]
    );
});

test('notifikasi wali hanya dikirim untuk pelanggaran sedang dan berat, sementara ringan tetap tercatat, memicu ambang BK, dan tampil di portal wali', function (): void {
    Notification::fake();

    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $student = Student::factory()->for($unit)->create();

    $guardianUser = User::factory()->create(['is_active' => true]);
    $guardianUser->assignRole(Role::Guardian->value);
    $guardian = Guardian::query()->create([
        'user_id' => $guardianUser->id,
        'name' => $guardianUser->name,
        'phone' => '081600000001',
        'relation' => GuardianRelation::Mother,
    ]);
    $guardian->students()->attach($student->id, ['relation' => GuardianRelation::Mother->value, 'is_primary' => true]);

    $actor = User::factory()->create(['is_active' => true]);
    $actor->assignRole(Role::Counselor->value);

    $ringan = PointRule::factory()->create([
        'unit_id' => $unit->id,
        'code' => 'P-RINGAN',
        'name' => 'Terlambat ringan',
        'category' => PointCategory::Violation,
        'severity' => PointSeverity::Ringan,
        'points' => 6,
    ]);
    $sedang = PointRule::factory()->create([
        'unit_id' => $unit->id,
        'code' => 'P-SEDANG',
        'name' => 'Atribut tidak lengkap',
        'category' => PointCategory::Violation,
        'severity' => PointSeverity::Sedang,
        'points' => 5,
    ]);
    $berat = PointRule::factory()->create([
        'unit_id' => $unit->id,
        'code' => 'P-BERAT',
        'name' => 'Merusak fasilitas',
        'category' => PointCategory::Violation,
        'severity' => PointSeverity::Berat,
        'points' => 20,
    ]);
    $kebaikan = PointRule::factory()->create([
        'unit_id' => $unit->id,
        'code' => 'KB-TEST',
        'name' => 'Menolong teman',
        'category' => PointCategory::GoodDeed,
        'severity' => null,
        'points' => 4,
    ]);

    DisciplineThreshold::query()->create([
        'unit_id' => $unit->id,
        'points' => 10,
        'action_name' => 'Pembinaan wali kelas',
        'notify_guardian' => false,
        'is_active' => true,
    ]);

    $service = app(BehaviorRecordService::class);

    // 2x pelanggaran ringan = 12 poin -> tanpa BehaviorRecordedNotification, tetapi ambang 10 poin terpicu
    $rec1 = $service->recordMany($actor, [$student->id], $ringan, '2026-12-01', null, null, $year)->firstOrFail();
    $service->recordMany($actor, [$student->id], $ringan, '2026-12-02', null, null, $year);

    Notification::assertNotSentTo($guardianUser, BehaviorRecordedNotification::class);
    expect(app(PointLedgerService::class)->balanceFor($student->id, $year->id, PointAccount::Violation))->toBe(12)
        ->and(DisciplineFollowup::query()->where('student_id', $student->id)->count())->toBe(1);

    // Pelanggaran sedang & berat serta kebaikan -> mengirim BehaviorRecordedNotification
    $service->recordMany($actor, [$student->id], $sedang, '2026-12-02', null, null, $year);
    $service->recordMany($actor, [$student->id], $berat, '2026-12-02', null, null, $year);
    $service->recordMany($actor, [$student->id], $kebaikan, '2026-12-02', null, null, $year);

    Notification::assertSentToTimes($guardianUser, BehaviorRecordedNotification::class, 3);

    // Pembatalan catatan ringan tidak memicu notifikasi
    $voided = $service->void($actor, $rec1, 'Salah catat');
    expect($voided->status)->toBe(BehaviorRecordStatus::Voided);
    Notification::assertSentToTimes($guardianUser, BehaviorRecordedNotification::class, 3);

    // Portal wali menampilkan tingkat keparahan pelanggaran ringan
    $this->actingAs($guardianUser)
        ->get(route('guardian.students.behavior.index', $student))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/behavior')
            ->where('records.3.severity', 'ringan')
            ->where('records.3.severity_label', 'Ringan')
        );
});
