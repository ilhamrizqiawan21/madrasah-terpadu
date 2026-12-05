<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbSelectionSessionService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->unit = Unit::factory()->create();
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2099-07-13'])->id,
        'name' => 'Gelombang sesi', 'quota' => 20, 'form_fee' => 100000, 'is_active' => true,
    ]);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->sessions = app(PpdbSelectionSessionService::class);
    $this->start = CarbonImmutable::parse('2027-01-10 09:00:00', 'Asia/Makassar');
});

test('gelombang yang sudah ada tetap memakai flow lama dan belum mempunyai sesi', function (): void {
    expect($this->wave->fresh()->flow)->toBe(PpdbFlow::Legacy)
        ->and($this->wave->fresh()->selection_booking_deadline)->toBeNull()
        ->and($this->wave->selectionSessions()->count())->toBe(0);
});

test('panitia dapat menyimpan sesi WITA dengan audit tanpa mengaktifkan flow baru', function (): void {
    $session = $this->sessions->save($this->wave, null, $this->start, $this->start->addHour(), true, $this->admin);
    expect($session->starts_at->format('Y-m-d H:i:s'))->toBe('2027-01-10 09:00:00')
        ->and($session->wave->id)->toBe($this->wave->id)
        ->and($this->wave->fresh()->flow)->toBe(PpdbFlow::Legacy)
        ->and(AuditLog::query()->where('action', 'ppdb.session_saved')->where('subject_id', $session->id)->exists())->toBeTrue();

    $updated = $this->sessions->save($this->wave, $session, $this->start, $this->start->addHours(2), false, $this->admin);
    expect($updated->id)->toBe($session->id)->and($updated->is_active)->toBeFalse();
});

test('sesi menolak rentang waktu yang tidak berurutan tanpa menulis data atau audit', function (): void {
    expect(fn () => $this->sessions->save($this->wave, null, $this->start, $this->start, true, $this->admin))
        ->toThrow(ValidationException::class);
    expect($this->wave->selectionSessions()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'ppdb.session_saved')->count())->toBe(0);
});

test('konfigurasi flow menyimpan tenggat WITA dan audit', function (): void {
    $deadline = CarbonImmutable::parse('2027-01-01 01:00:00', 'UTC');
    $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, $deadline, $this->admin);
    expect($this->wave->fresh()->flow)->toBe(PpdbFlow::Staged)
        ->and($this->wave->fresh()->selection_booking_deadline->format('Y-m-d H:i:s'))->toBe('2027-01-01 09:00:00')
        ->and(AuditLog::query()->where('action', 'ppdb.flow_configured')->exists())->toBeTrue();
});

test('flow tidak dapat diganti setelah sesi tersedia', function (): void {
    $this->sessions->save($this->wave, null, $this->start, $this->start->addHour(), true, $this->admin);
    expect(fn () => $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, $this->start, $this->admin))
        ->toThrow(ValidationException::class);
});

test('staf berizin hanya dapat mengelola sesi dan konfigurasi flow unit sendiri', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::StudentsManage->value);
    expect(fn () => $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, $this->start, $user))
        ->toThrow(AuthorizationException::class);
    StaffProfile::query()->create(['user_id' => $user->id, 'unit_id' => $this->unit->id]);
    $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, $this->start, $user);
    $session = $this->sessions->save($this->wave, null, $this->start, $this->start->addHour(), true, $user);
    expect($session->ppdb_wave_id)->toBe($this->wave->id);
});

test('flow yang sudah diumumkan tidak dapat diganti dan flow baru memerlukan tenggat', function (): void {
    expect(fn () => $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, null, $this->admin))
        ->toThrow(ValidationException::class);
    $this->wave->update(['announced_at' => now()]);
    expect(fn () => $this->sessions->configureFlow($this->wave, PpdbFlow::Staged, $this->start, $this->admin))
        ->toThrow(ValidationException::class);
    expect($this->wave->fresh()->flow)->toBe(PpdbFlow::Legacy);
});

test('panitia tidak dapat memindahkan sesi ke gelombang lain', function (): void {
    $session = $this->sessions->save($this->wave, null, $this->start, $this->start->addHour(), true, $this->admin);
    $other = $this->wave->replicate();
    $other->name = 'Gelombang lain';
    $other->save();
    expect(fn () => $this->sessions->save($other, $session, $this->start, $this->start->addHour(), true, $this->admin))
        ->toThrow(ValidationException::class);
    expect($session->fresh()->ppdb_wave_id)->toBe($this->wave->id);
});

test('pengguna tanpa izin atau dari unit lain tidak dapat mengelola sesi', function (): void {
    $user = User::factory()->create();
    expect(fn () => $this->sessions->save($this->wave, null, $this->start, $this->start->addHour(), true, $user))
        ->toThrow(AuthorizationException::class);
    $user->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $user->id, 'unit_id' => Unit::factory()->create()->id]);
    expect(fn () => $this->sessions->save($this->wave, null, $this->start, $this->start->addHour(), true, $user))
        ->toThrow(AuthorizationException::class);
    expect($this->wave->selectionSessions()->count())->toBe(0);
});
