<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role as RoleEnum;
use App\Enums\SelectionAttendance;
use App\Models\AcademicYear;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->year = AcademicYear::factory()->create(['name' => '2027/2028', 'starts_on' => '2027-07-12']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
});

afterEach(fn () => Carbon::setTestNow());

test('gelombang baru langsung membuka halaman pengaturannya di tab jadwal', function (): void {
    $response = $this->actingAs($this->admin)->post(route('admin.ppdb.waves.store'), [
        'unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'Gelombang 1', 'quota' => 20, 'form_fee' => 0, 'is_active' => '1',
    ]);
    $wave = PpdbWave::query()->sole();
    $response->assertRedirect(route('admin.ppdb.waves.show', ['wave' => $wave, 'tab' => 'jadwal']));

    $this->get(route('admin.ppdb.waves.show', ['wave' => $wave, 'tab' => 'jadwal']))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('admin/ppdb/wave-detail')->where('tab', 'jadwal')
        ->where('wave.id', $wave->id)->where('wave.flow', 'staged')->has('wave.sessions', 0)->has('wave.requirement_preset'));
});

test('staf unit lain tidak bisa membuka pengaturan gelombang', function (): void {
    $wave = PpdbWave::query()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'Gelombang 1', 'quota' => 20, 'form_fee' => 0, 'is_active' => true]);
    $staff = User::factory()->create();
    $staff->givePermissionTo('students.manage');
    $staff->assignRole(RoleEnum::UnitHead->value);

    $this->actingAs($staff)->get(route('admin.ppdb.waves.show', $wave))->assertForbidden();
});

test('data pendaftar menampilkan tahap sesuai keadaan sebenarnya', function (array $state, string $label): void {
    $wave = PpdbWave::query()->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'Gelombang 1', 'quota' => 20, 'form_fee' => 150000, 'is_active' => true, 'flow' => PpdbFlow::Staged]);
    $session = $wave->selectionSessions()->create(['starts_at' => '2026-12-09 08:00', 'ends_at' => '2026-12-09 10:00', 'capacity' => 10, 'is_active' => true]);
    if ($state['announced'] ?? false) {
        $wave->forceFill(['announced_at' => now()])->save();
    }
    PpdbApplicant::query()->forceCreate([
        'unit_id' => $this->unit->id, 'ppdb_wave_id' => $wave->id, 'registration_number' => 'MI-0001', 'name' => 'Calon', 'gender' => 'L',
        'status' => $state['status'] ?? PpdbApplicant::PAID, 'decision' => $state['decision'] ?? 'pending',
        'selection_session_id' => ($state['session'] ?? true) ? $session->id : null,
        'selection_attendance' => $state['attendance'] ?? SelectionAttendance::Scheduled->value,
    ]);

    $this->actingAs($this->admin)->get(route('admin.ppdb.applicants.index', ['unit_id' => $this->unit->id]))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('applicants.data.0.stage.label', $label));
})->with([
    'belum bayar' => [['status' => 'registered', 'session' => false], 'Belum bayar formulir'],
    'belum pilih jadwal' => [['session' => false], 'Belum pilih jadwal tes'],
    'menunggu tes' => [[], 'Menunggu hari tes'],
    'sudah tes' => [['attendance' => 'present'], 'Menunggu penilaian'],
    'sudah dinilai' => [['attendance' => 'present', 'decision' => 'passed'], 'Menunggu pengumuman'],
    'lulus diumumkan' => [['attendance' => 'present', 'decision' => 'passed', 'announced' => true], 'Belum bayar uang pangkal'],
    'tidak lulus' => [['attendance' => 'present', 'decision' => 'failed', 'announced' => true], 'Tidak lulus'],
]);
