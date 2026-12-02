<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\GuardianRelation;
use App\Enums\PointCategory;
use App\Enums\PointSeverity;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\FeatureFlag;
use App\Models\Guardian;
use App\Models\PointRule;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Behavior\BehaviorRecordService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');

    FeatureFlag::query()->updateOrCreate(
        ['key' => Feature::Behavior->value],
        ['enabled' => true]
    );
});

test('wali dapat melihat dan mengunduh bukti foto perilaku anaknya sendiri dan mendapat 404 untuk anak lain atau catatan batal', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->active()->create();
    $ownChild = Student::factory()->for($unit)->create();
    $otherChild = Student::factory()->for($unit)->create();

    $guardianUser = User::factory()->create(['is_active' => true]);
    $guardianUser->assignRole(Role::Guardian->value);
    $guardian = Guardian::query()->create([
        'user_id' => $guardianUser->id,
        'name' => $guardianUser->name,
        'phone' => '081700000001',
        'relation' => GuardianRelation::Father,
    ]);
    $guardian->students()->attach($ownChild->id, ['relation' => GuardianRelation::Father->value, 'is_primary' => true]);

    $bk = User::factory()->create(['is_active' => true]);
    $bk->assignRole(Role::Counselor->value);

    $rule = PointRule::factory()->create([
        'unit_id' => $unit->id,
        'code' => 'P-08',
        'name' => 'Meninggalkan kelas tanpa izin',
        'category' => PointCategory::Violation,
        'severity' => PointSeverity::Berat,
        'points' => 20,
    ]);

    $service = app(BehaviorRecordService::class);
    $ownRecord = $service->recordMany(
        $bk,
        [$ownChild->id],
        $rule,
        '2026-12-02',
        'Keluar gerbang',
        UploadedFile::fake()->image('bukti-own.jpg'),
        $year,
    )->firstOrFail();

    $otherRecord = $service->recordMany(
        $bk,
        [$otherChild->id],
        $rule,
        '2026-12-02',
        'Keluar gerbang',
        UploadedFile::fake()->image('bukti-other.jpg'),
        $year,
    )->firstOrFail();

    $expectedUrl = route('guardian.students.behavior.evidence', [
        'student' => $ownChild->id,
        'behaviorRecord' => $ownRecord->id,
    ], false);

    $this->actingAs($guardianUser)
        ->get(route('guardian.students.behavior.index', $ownChild))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/behavior')
            ->where('records.0.evidence_url', $expectedUrl)
        );

    $this->actingAs($guardianUser)
        ->get($expectedUrl)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // IDOR: catatan anak lain diakses lewat anak sendiri -> 404
    $this->actingAs($guardianUser)
        ->get(route('guardian.students.behavior.evidence', [
            'student' => $ownChild->id,
            'behaviorRecord' => $otherRecord->id,
        ]))
        ->assertNotFound();

    // IDOR: anak milik wali lain -> 404
    $this->actingAs($guardianUser)
        ->get(route('guardian.students.behavior.evidence', [
            'student' => $otherChild->id,
            'behaviorRecord' => $otherRecord->id,
        ]))
        ->assertNotFound();

    // Catatan dibatalkan -> 404
    $service->void($bk, $ownRecord, 'Salah catat');
    $this->actingAs($guardianUser)
        ->get($expectedUrl)
        ->assertNotFound();
});
