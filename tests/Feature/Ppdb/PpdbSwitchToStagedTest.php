<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbSelectionSessionService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2027-07-01'])->id,
        'name' => 'Gelombang 1', 'quota' => 20, 'form_fee' => 100000, 'is_active' => true,
    ]);
    $this->admin = User::factory()->create(['username' => 'admin.ppdb']);
    $this->admin->assignRole(Role::Admin->value);
    $this->applicant = PpdbApplicant::query()->forceCreate([
        'unit_id' => $this->unit->id, 'ppdb_wave_id' => $this->wave->id, 'registration_number' => 'MI-0001',
        'name' => 'Pendaftar Lama', 'gender' => 'L', 'status' => PpdbApplicant::PAID, 'decision' => 'pending',
    ]);
    $this->sessions = app(PpdbSelectionSessionService::class);
    $this->deadline = CarbonImmutable::parse('2027-01-31 23:59', 'Asia/Makassar');
});

afterEach(fn () => Carbon::setTestNow());

test('gelombang legacy berpendaftar dialihkan ke alur bertahap dengan audit, data pendaftar tidak berubah', function (): void {
    expect(fn () => $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, $this->deadline, $this->admin))
        ->toThrow(ValidationException::class);

    $this->sessions->switchLegacyWaveToStaged($this->wave, $this->deadline, $this->admin, 'Permintaan klien');

    $wave = $this->wave->fresh();
    expect($wave->flow)->toBe(PpdbFlow::Staged)
        ->and($wave->selection_booking_deadline->format('Y-m-d H:i'))->toBe('2027-01-31 23:59')
        ->and($this->applicant->fresh()->only(['status', 'decision']))->toBe(['status' => 'paid', 'decision' => 'pending'])
        ->and(AuditLog::query()->where('action', 'ppdb.flow_switched_to_staged')->count())->toBe(1);

    expect(fn () => $this->sessions->switchLegacyWaveToStaged($wave, $this->deadline, $this->admin, 'Ulang'))
        ->toThrow(ValidationException::class, 'sudah memakai alur bertahap');
});

test('pengalihan ditolak bila sudah diumumkan, ada pendaftar terkonversi, batas sudah lewat, atau tanpa alasan', function (): void {
    expect(fn () => $this->sessions->switchLegacyWaveToStaged($this->wave, CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Makassar'), $this->admin, 'x'))
        ->toThrow(ValidationException::class, 'masa depan');
    expect(fn () => $this->sessions->switchLegacyWaveToStaged($this->wave, $this->deadline, $this->admin, ' '))
        ->toThrow(ValidationException::class, 'Alasan');

    $this->applicant->forceFill(['status' => PpdbApplicant::CONVERTED])->save();
    expect(fn () => $this->sessions->switchLegacyWaveToStaged($this->wave, $this->deadline, $this->admin, 'x'))
        ->toThrow(ValidationException::class, 'sudah menjadi siswa');

    $this->applicant->forceFill(['status' => PpdbApplicant::PAID])->save();
    $this->wave->forceFill(['announced_at' => now()])->save();
    expect(fn () => $this->sessions->switchLegacyWaveToStaged($this->wave, $this->deadline, $this->admin, 'x'))
        ->toThrow(ValidationException::class, 'sudah diumumkan');
    expect($this->wave->fresh()->flow)->toBe(PpdbFlow::Legacy);
});

test('perintah artisan meminta argumen lengkap lalu mengalihkan gelombang', function (): void {
    $this->artisan('ppdb:switch-to-staged', ['wave' => $this->wave->id])->assertFailed();
    $this->artisan('ppdb:switch-to-staged', [
        'wave' => $this->wave->id, '--deadline' => '2027-01-31 23:59', '--by' => 'admin.ppdb', '--reason' => 'Permintaan klien', '--force' => true,
    ])->assertSuccessful();
    expect($this->wave->fresh()->flow)->toBe(PpdbFlow::Staged);
});

test('batas pilih sesi gelombang bertahap dapat diubah panitia sampai pengumuman, hanya ke masa depan', function (): void {
    $this->sessions->switchLegacyWaveToStaged($this->wave, $this->deadline, $this->admin, 'Permintaan klien');
    $later = CarbonImmutable::parse('2027-03-31 23:59', 'Asia/Makassar');

    $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, $later, $this->admin);
    expect($this->wave->fresh()->selection_booking_deadline->format('Y-m-d H:i'))->toBe('2027-03-31 23:59')
        ->and(AuditLog::query()->where('action', 'ppdb.booking_deadline_changed')->count())->toBe(1);

    expect(fn () => $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Makassar'), $this->admin))
        ->toThrow(ValidationException::class, 'masa depan');
    expect(fn () => $this->sessions->configureFlow($this->wave, PpdbFlow::Legacy, null, $this->admin))
        ->toThrow(ValidationException::class);

    $this->wave->forceFill(['announced_at' => now()])->save();
    expect(fn () => $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, $later->addDay(), $this->admin))
        ->toThrow(ValidationException::class, 'setelah pengumuman');
});
