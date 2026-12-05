<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Enums\SelectionAttendance;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\PpdbApplicant;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->otherUnit = Unit::factory()->create(['code' => 'RA']);
    $year = AcademicYear::factory()->create(['starts_on' => '2099-07-13']);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id, 'academic_year_id' => $year->id,
        'name' => 'Gelombang staged', 'quota' => 20, 'form_fee' => 0, 'flow' => PpdbFlow::Staged,
    ]);
    $this->session = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $this->wave->id,
        'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'capacity' => 15,
    ]);
});

function scheduleApplicant(PpdbWave $wave, PpdbSelectionSession $session, string $number, string $name): PpdbApplicant
{
    return PpdbApplicant::query()->forceCreate([
        'unit_id' => $wave->unit_id, 'ppdb_wave_id' => $wave->id,
        'registration_number' => $number, 'name' => $name, 'gender' => 'L',
        'status' => PpdbApplicant::PAID, 'selection_session_id' => $session->id,
        'selection_attendance' => SelectionAttendance::Scheduled,
    ]);
}

test('jadwal hanya menampilkan gelombang staged dan rekap sesi terpilih', function (): void {
    PpdbWave::query()->create([
        'unit_id' => $this->unit->id, 'academic_year_id' => $this->wave->academic_year_id,
        'name' => 'Gelombang legacy', 'quota' => 20, 'form_fee' => 0, 'flow' => PpdbFlow::Legacy,
    ]);
    scheduleApplicant($this->wave, $this->session, 'S-001', 'Ahmad');

    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', [
        'wave' => $this->wave->id, 'session' => $this->session->id,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('waves', 1)
        ->where('selectedWave.id', $this->wave->id)
        ->where('sessions.0.booked_count', 1)
        ->where('sessions.0.scheduled_count', 1)
        ->where('participants.0.can_record', true)
        ->where('participants.0.attendance_label', 'Belum dicatat'));
});

test('jadwal mencari dan menyaring peserta di server dengan urutan tanggal dan jam', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00:00', 'Asia/Makassar'));
    $later = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $this->wave->id,
        'starts_at' => now()->addDay()->setTime(8, 0),
        'ends_at' => now()->addDay()->setTime(9, 0),
        'capacity' => 15,
    ]);
    $first = scheduleApplicant($this->wave, $this->session, 'S-010', 'Ahmad');
    $second = scheduleApplicant($this->wave, $later, 'S-011', 'Budi');
    $second->forceFill(['selection_attendance' => SelectionAttendance::Present])->save();

    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', [
        'wave' => $this->wave->id,
        'q' => 'S-011',
        'date_from' => '2027-01-02',
        'date_to' => '2027-01-02',
        'attendance' => SelectionAttendance::Present->value,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.q', 'S-011')
        ->where('filters.date_from', '2027-01-02')
        ->where('filters.date_to', '2027-01-02')
        ->where('filters.attendance', 'present')
        ->has('participants', 1)
        ->where('participants.0.id', $second->id)
        ->where('participants.0.name', 'Budi'));

    expect($first->fresh()->selection_attendance)->toBe(SelectionAttendance::Scheduled);
});

test('jadwal menampilkan tab belum terjadwal dalam tabel yang sama', function (): void {
    $unassigned = PpdbApplicant::query()->forceCreate([
        'unit_id' => $this->wave->unit_id,
        'ppdb_wave_id' => $this->wave->id,
        'registration_number' => 'S-020',
        'name' => 'Citra',
        'gender' => 'P',
        'status' => PpdbApplicant::PAID,
        'fee_paid_at' => now(),
    ]);

    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', [
        'wave' => $this->wave->id,
        'tab' => 'unassigned',
        'q' => 'Citra',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.tab', 'unassigned')
        ->has('participants', 1)
        ->where('participants.0.id', $unassigned->id)
        ->where('participants.0.can_place', true));
});

test('hasil yang sudah diumumkan tidak dapat dipindah dari jadwal', function (): void {
    $applicant = scheduleApplicant($this->wave, $this->session, 'S-030', 'Dina');
    $applicant->forceFill([
        'decision' => 'passed',
        'result_announced_at' => now(),
    ])->save();

    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', [
        'wave' => $this->wave->id,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('participants.0.id', $applicant->id)
        ->where('participants.0.can_reschedule', false));
});

test('saringan unit tidak membocorkan jadwal unit lain saat mencari', function (): void {
    $otherWave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => $this->wave->academic_year_id,
        'name' => 'Gelombang MI lain',
        'quota' => 20,
        'form_fee' => 0,
        'flow' => PpdbFlow::Staged,
    ]);
    $otherSession = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $otherWave->id,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHour(),
        'capacity' => 15,
    ]);
    scheduleApplicant($otherWave, $otherSession, 'S-040', 'Tidak Terlihat');

    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', [
        'unit_id' => $this->otherUnit->id,
        'q' => 'Tidak Terlihat',
    ]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('participants', 0)
        ->where('filters.unit_id', $this->otherUnit->id));
});

test('admin mengikuti unit gelombang yang dipilih dari URL', function (): void {
    $ra = Unit::factory()->create(['code' => 'RA2']);
    $wave = PpdbWave::query()->create([
        'unit_id' => $ra->id, 'academic_year_id' => $this->wave->academic_year_id,
        'name' => 'Gelombang RA', 'quota' => 20, 'form_fee' => 0, 'flow' => PpdbFlow::Staged,
    ]);

    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', [
        'unit_id' => $this->unit->id, 'wave' => $wave->id,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.unit_id', $ra->id)
        ->where('waves.0.value', (string) $wave->id));
});

test('kehadiran massal sukses mencatat semua peserta dalam sesi', function (): void {
    $first = scheduleApplicant($this->wave, $this->session, 'S-001', 'Ahmad');
    $second = scheduleApplicant($this->wave, $this->session, 'S-002', 'Budi');

    $this->actingAs($this->admin)->post(route('admin.ppdb.schedule.attendance'), [
        'applicant_ids' => [$first->id, $second->id], 'attendance' => 'present',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($first->fresh()->selection_attendance)->toBe(SelectionAttendance::Present)
        ->and($second->fresh()->selection_attendance)->toBe(SelectionAttendance::Present);
});

test('kehadiran yang sudah dicatat dapat dikoreksi massal dan tetap dapat dipilih', function (): void {
    $applicant = scheduleApplicant($this->wave, $this->session, 'S-004', 'Dewi');

    $this->actingAs($this->admin)->post(route('admin.ppdb.schedule.attendance'), [
        'applicant_ids' => [$applicant->id], 'attendance' => 'present',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', [
        'wave' => $this->wave->id, 'session' => $this->session->id,
    ]))->assertInertia(fn (Assert $page) => $page
        ->where('participants.0.attendance', 'present')
        ->where('participants.0.can_record', true));

    $this->actingAs($this->admin)->post(route('admin.ppdb.schedule.attendance'), [
        'applicant_ids' => [$applicant->id], 'attendance' => 'absent',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($applicant->fresh()->selection_attendance)->toBe(SelectionAttendance::Absent)
        ->and(AuditLog::query()->where('action', 'ppdb.attendance_recorded')
            ->where('subject_type', PpdbApplicant::class)
            ->where('subject_id', $applicant->id)->count())->toBe(2);
});

test('kehadiran massal batal seluruhnya dan menyebut peserta yang tidak sah', function (): void {
    $valid = scheduleApplicant($this->wave, $this->session, 'S-001', 'Ahmad');
    $future = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $this->wave->id,
        'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2), 'capacity' => 15,
    ]);
    $invalid = scheduleApplicant($this->wave, $future, 'S-002', 'Budi');

    $this->actingAs($this->admin)->post(route('admin.ppdb.schedule.attendance'), [
        'applicant_ids' => [$valid->id, $invalid->id], 'attendance' => 'present',
    ])->assertSessionHasErrors(['applicant_ids']);

    expect(session('errors')->get('applicant_ids')[0])->toContain('Budi')
        ->and($valid->fresh()->selection_attendance)->toBe(SelectionAttendance::Scheduled);
});

test('sesi yang belum dimulai menolak kehadiran dan menyebut peserta', function (): void {
    $future = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $this->wave->id,
        'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2), 'capacity' => 15,
    ]);
    $applicant = scheduleApplicant($this->wave, $future, 'S-003', 'Citra');

    $this->actingAs($this->admin)->post(route('admin.ppdb.schedule.attendance'), [
        'applicant_ids' => [$applicant->id], 'attendance' => 'absent',
    ])->assertSessionHasErrors(['applicant_ids']);

    expect(session('errors')->get('applicant_ids')[0])->toContain('Citra')
        ->and($applicant->fresh()->selection_attendance)->toBe(SelectionAttendance::Scheduled);
});

test('staf unit lain ditolak saat membuka gelombang lewat URL', function (): void {
    $staff = User::factory()->create();
    $staff->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $staff->id, 'unit_id' => $this->otherUnit->id]);

    $this->actingAs($staff)->get(route('admin.ppdb.schedule.index', ['wave' => $this->wave->id]))->assertForbidden();
});

test('navigasi menempatkan dashboard ppdb di urutan pertama penerimaan siswa', function (): void {
    $group = collect(Navigation::forUser($this->admin))->firstWhere('key', 'ppdb');

    expect(array_column($group['items'], 'label'))->toBe([
        'Dashboard PPDB', 'Pengaturan PPDB', 'Data Pendaftar', 'Pembayaran PPDB', 'Jadwal Seleksi', 'Seleksi & Penerimaan',
    ]);
});

test('dashboard ppdb dan jadwal seleksi adalah dua halaman terpisah', function (): void {
    $this->actingAs($this->admin)->get(route('admin.ppdb.dashboard', ['wave' => $this->wave->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/ppdb/dashboard'));
    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', ['wave' => $this->wave->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/ppdb/schedule'));
});

test('jadwal memuat pendaftar lunas yang belum memilih beserta akhir jendela walau belum ada sesi', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00:00', 'Asia/Makassar'));
    $wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id, 'academic_year_id' => $this->wave->academic_year_id,
        'name' => 'Jadwal otomatis', 'quota' => 20, 'form_fee' => 100000, 'flow' => PpdbFlow::Staged,
    ]);
    $ready = PpdbApplicant::query()->forceCreate([
        'unit_id' => $wave->unit_id, 'ppdb_wave_id' => $wave->id, 'registration_number' => 'S-101',
        'name' => 'Hasan', 'gender' => 'L', 'status' => PpdbApplicant::PAID, 'fee_paid_at' => now(),
    ]);
    $ready->replicate()->forceFill([
        'registration_number' => 'S-102', 'status' => PpdbApplicant::REGISTERED, 'fee_paid_at' => null,
    ])->save();

    $this->actingAs($this->admin)->get(route('admin.ppdb.schedule.index', ['wave' => $wave->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sessions', [])
            ->where('canAssign', true)
            ->where('interviewHours.5', ['08:00', '09:00', '10:00'])
            ->has('unassigned', 1)
            ->where('unassigned.0.id', $ready->id)
            ->where('unassigned.0.name', 'Hasan')
            ->where('unassigned.0.fee_paid_at', '2027-01-01T09:00:00+08:00')
            ->where('unassigned.0.window_ends_on', '2027-01-08'));
});
