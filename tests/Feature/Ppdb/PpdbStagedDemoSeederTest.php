<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\Demo\PpdbStagedDemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('seeder contoh PPDB bertahap menyiapkan gelombang 1 dan gelombang contoh yang sudah diumumkan', function (): void {
    Carbon::setTestNow('2026-12-05 09:00:00');
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $unit = Unit::factory()->create(['code' => 'MI']);
    $year = AcademicYear::factory()->create(['name' => '2027/2028', 'starts_on' => '2027-07-01']);
    $admin = User::factory()->create(['username' => 'admin.uji']);
    $admin->assignRole(RoleEnum::Admin->value);
    $wave = PpdbWave::query()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'name' => 'Gelombang 1 - Inden / Dini',
        'quota' => 20, 'form_fee' => 150000, 'is_active' => true, 'opens_on' => '2026-12-01', 'closes_on' => '2027-06-30', 'flow' => PpdbFlow::Legacy]);
    PpdbApplicant::query()->forceCreate(['unit_id' => $unit->id, 'ppdb_wave_id' => $wave->id, 'registration_number' => 'MI-0001', 'name' => 'Lama', 'gender' => 'L', 'status' => 'registered', 'decision' => 'pending']);

    $this->seed(PpdbStagedDemoSeeder::class);

    expect($wave->fresh()->flow)->toBe(PpdbFlow::Staged)
        ->and($wave->fresh()->selectionSessions()->count())->toBe(3)
        ->and($wave->fresh()->min_age_months)->toBe(72);
    $example = PpdbWave::query()->where('name', 'Gelombang Contoh - Sudah Diumumkan')->sole();
    expect($example->announced_at)->not->toBeNull()
        ->and(PpdbEntranceBill::query()->count())->toBe(2)
        ->and(PpdbEntranceBill::query()->whereNotNull('paid_at')->count())->toBe(1)
        ->and(PpdbEntranceBill::query()->whereHas('applicant', fn ($q) => $q->where('gender', 'P'))->value('amount'))->toBe(2300000)
        ->and(Hash::check('orangtua', User::query()->where('username', '081299900001')->value('password')))->toBeTrue();
    Carbon::setTestNow();
});
