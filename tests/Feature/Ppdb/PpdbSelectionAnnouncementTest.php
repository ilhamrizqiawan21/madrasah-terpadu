<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\PpdbApplicant;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => Unit::factory()->create()->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2099-07-13'])->id,
        'name' => 'Gelombang seleksi', 'quota' => 20, 'form_fee' => 0, 'flow' => PpdbFlow::Staged,
    ]);
});

test('seleksi tanpa pilihan gelombang tidak mengirim aksi pengumuman', function (): void {
    $this->actingAs($this->admin)->get(route('admin.ppdb.selection.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('announcement', null)->has('waves', 1));
});

test('admin mengikuti unit gelombang yang dipilih dari URL seleksi', function (): void {
    $ra = Unit::factory()->create(['code' => 'RA2']);
    $wave = PpdbWave::query()->create([
        'unit_id' => $ra->id, 'academic_year_id' => $this->wave->academic_year_id,
        'name' => 'Gelombang RA', 'quota' => 20, 'form_fee' => 0, 'flow' => PpdbFlow::Staged,
    ]);

    $this->actingAs($this->admin)->get(route('admin.ppdb.selection.index', [
        'unit_id' => $this->wave->unit_id, 'wave' => $wave->id,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.unit_id', $ra->id)
        ->where('waves.0.value', (string) $wave->id));
});

test('ringkasan pengumuman menghitung seluruh gelombang tanpa dipengaruhi filter keputusan', function (): void {
    $session = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $this->wave->id,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHour(),
    ]);
    foreach ([['passed', 'present'], ['failed', 'present'], ['pending', 'scheduled']] as $i => [$decision, $attendance]) {
        PpdbApplicant::query()->forceCreate([
            'unit_id' => $this->wave->unit_id, 'ppdb_wave_id' => $this->wave->id,
            'registration_number' => 'SUMMARY-'.$i, 'name' => 'Peserta '.$i, 'gender' => 'L',
            'status' => PpdbApplicant::PAID, 'decision' => $decision,
            'selection_session_id' => $attendance === 'scheduled' ? $session->id : null,
            'selection_attendance' => $attendance,
        ]);
    }
    $this->actingAs($this->admin)->get(route('admin.ppdb.selection.index', ['wave' => $this->wave->id, 'decision' => 'passed']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('announcement.passed', 1)->where('announcement.failed', 1)
        ->where('announcement.pending', 1)->where('announcement.not_recorded', 1)
        ->where('announcement.disabled_reason', 'Masih ada 1 pendaftar belum dinilai.')
        ->has('applicants.data', 1));
});

test('peserta tidak hadir yang sudah dinilai tidak mengunci pengumuman', function (): void {
    $session = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $this->wave->id,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHour(),
    ]);
    PpdbApplicant::query()->forceCreate([
        'unit_id' => $this->wave->unit_id, 'ppdb_wave_id' => $this->wave->id,
        'registration_number' => 'ABSENT-1', 'name' => 'Peserta tidak hadir', 'gender' => 'L',
        'status' => PpdbApplicant::PAID, 'decision' => 'failed',
        'selection_session_id' => $session->id, 'selection_attendance' => 'absent',
    ]);

    $this->actingAs($this->admin)->get(route('admin.ppdb.selection.index', ['wave' => $this->wave->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('announcement.not_recorded', 0)
        ->where('announcement.disabled_reason', null));
});

test('peserta terjadwal dengan sesi membuat pengumuman menunggu pencatatan kehadiran', function (): void {
    $session = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $this->wave->id,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHour(),
    ]);
    PpdbApplicant::query()->forceCreate([
        'unit_id' => $this->wave->unit_id, 'ppdb_wave_id' => $this->wave->id,
        'registration_number' => 'SCHEDULED-1', 'name' => 'Peserta terjadwal', 'gender' => 'P',
        'status' => PpdbApplicant::PAID, 'decision' => 'failed',
        'selection_session_id' => $session->id, 'selection_attendance' => 'scheduled',
    ]);

    $this->actingAs($this->admin)->get(route('admin.ppdb.selection.index', ['wave' => $this->wave->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('announcement.not_recorded', 1)
        ->where('announcement.disabled_reason', 'Masih ada 1 pendaftar yang kehadirannya belum dicatat.'));
});

test('gelombang unit lain dan gelombang legacy tidak dapat dipilih lewat URL seleksi', function (): void {
    $staff = User::factory()->create();
    $staff->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $staff->id, 'unit_id' => Unit::factory()->create()->id]);
    $this->actingAs($staff)->get(route('admin.ppdb.selection.index', ['wave' => $this->wave->id]))->assertForbidden();
    $this->wave->forceFill(['flow' => PpdbFlow::Legacy])->save();
    $this->actingAs($this->admin)->get(route('admin.ppdb.selection.index', ['wave' => $this->wave->id]))->assertNotFound();
});

test('gelombang diumumkan tetap dapat diatur saat kehadiran belum dicatat', function (): void {
    $this->wave->forceFill(['announced_at' => now(), 'show_scores' => true, 'reregistration_deadline' => '2099-06-01'])->save();
    $session = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $this->wave->id,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHour(),
    ]);
    PpdbApplicant::query()->forceCreate([
        'unit_id' => $this->wave->unit_id, 'ppdb_wave_id' => $this->wave->id,
        'registration_number' => 'READY-1', 'name' => 'Peserta siap', 'gender' => 'P',
        'status' => PpdbApplicant::PAID, 'decision' => 'passed',
        'selection_session_id' => $session->id, 'selection_attendance' => 'scheduled',
    ]);
    $this->actingAs($this->admin)->get(route('admin.ppdb.selection.index', ['wave' => $this->wave->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('announcement.announced', true)->where('announcement.show_scores', true)
        ->where('announcement.reregistration_deadline', '2099-06-01')
        ->where('announcement.disabled_reason', null));
});
