<?php

declare(strict_types=1);

use App\Enums\Permission;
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
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbSelectionSessionService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00:00', 'Asia/Makassar'));
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => Unit::factory()->create(['code' => 'MI'])->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2028-07-01'])->id,
        'name' => 'Gelombang 1', 'quota' => 20, 'form_fee' => 100000, 'is_active' => true,
    ]);
    $this->service = app(PpdbSelectionSessionService::class);
    $this->service->configureFlow($this->wave, PpdbFlow::Staged, CarbonImmutable::now()->addDays(2), $this->admin);
});

function settingsApplicant(PpdbWave $wave, string $number, string $gender = 'L'): PpdbApplicant
{
    $applicant = new PpdbApplicant;
    $applicant->forceFill([
        'unit_id' => $wave->unit_id, 'ppdb_wave_id' => $wave->id,
        'registration_number' => $number, 'name' => 'Pendaftar '.$number, 'gender' => $gender,
        'status' => PpdbApplicant::PAID, 'fee_paid_at' => now(),
        'selection_attendance' => SelectionAttendance::Scheduled, 'decision' => 'pending',
    ])->save();

    return $applicant;
}

test('gelombang tanpa pengaturan memakai bawaan konfigurasi', function (): void {
    expect($this->wave->fresh()->interviewSettings())->toBe([
        'hours' => [
            1 => ['08:00', '09:00', '10:00', '11:00'], 2 => ['08:00', '09:00', '10:00', '11:00'],
            3 => ['08:00', '09:00', '10:00', '11:00'], 4 => ['08:00', '09:00', '10:00', '11:00'],
            5 => ['08:00', '09:00', '10:00'],
        ],
        'capacity' => 2, 'window_days' => 5, 'duration_minutes' => 60,
    ]);
});

test('panitia mengubah jam kuota dan jendela lalu portal dan pemesanan mengikutinya', function (): void {
    $first = settingsApplicant($this->wave, 'S-1');
    $this->service->book($first, '2027-01-04', '08:00', $this->admin);
    $slot = PpdbSelectionSession::query()->sole();
    expect($slot->capacity)->toBe(2);

    $this->actingAs($this->admin)->put(route('admin.ppdb.waves.interview.update', $this->wave), [
        'hours' => [1 => ['10:00', '08:00'], 2 => [], 3 => ['13:00'], 4 => [], 5 => []],
        'capacity' => 3,
        'window_days' => 2,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $wave = $this->wave->fresh();
    expect($wave->interviewSettings()['hours'])->toBe([1 => ['08:00', '10:00'], 2 => [], 3 => ['13:00'], 4 => [], 5 => []])
        ->and($wave->interviewSettings()['capacity'])->toBe(3)
        ->and($slot->fresh()->capacity)->toBe(3)
        ->and(AuditLog::query()->where('action', 'ppdb.interview_configured')->count())->toBe(1);

    $second = settingsApplicant($this->wave, 'S-2');
    $booking = app(PpdbPortalService::class)->selectionBooking($second);
    expect(array_column($booking['days'], 'date'))->toBe(['2027-01-04', '2027-01-06'])
        ->and(array_column($booking['days'][0]['slots'], 'time'))->toBe(['08:00', '10:00'])
        ->and($booking['days'][0]['slots'][0])->toMatchArray(['capacity' => 3, 'booked_count' => 1, 'remaining' => 2]);

    $this->service->book($second, '2027-01-04', '08:00', $this->admin);
    $this->service->book(settingsApplicant($this->wave, 'S-3'), '2027-01-04', '08:00', $this->admin);
    expect(fn () => $this->service->book(settingsApplicant($this->wave, 'S-4'), '2027-01-04', '08:00', $this->admin))
        ->toThrow(ValidationException::class, 'Kuota sesi sudah penuh. Pilih sesi lain.');
    expect(fn () => $this->service->book(settingsApplicant($this->wave, 'S-5'), '2027-01-05', '08:00', $this->admin))
        ->toThrow(ValidationException::class);
});

test('pengaturan wawancara menolak jam tidak sah dan gelombang yang sudah diumumkan', function (array $payload, string $field): void {
    $this->actingAs($this->admin)->put(route('admin.ppdb.waves.interview.update', $this->wave), [
        'hours' => [1 => ['08:00']], 'capacity' => 2, 'window_days' => 5, ...$payload,
    ])->assertSessionHasErrors($field);
})->with([
    'jam tidak bulat' => [['hours' => [1 => ['08:30']]], 'hours'],
    'jam terlalu malam' => [['hours' => [1 => ['19:00']]], 'hours'],
    'tanpa jam' => [['hours' => [1 => [], 2 => []]], 'hours'],
    'kuota nol' => [['capacity' => 0], 'capacity'],
    'jendela terlalu panjang' => [['window_days' => 30], 'window_days'],
]);

test('pengaturan wawancara terkunci setelah pengumuman dan untuk staf unit lain', function (): void {
    $staff = User::factory()->create();
    $staff->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $staff->id, 'unit_id' => Unit::factory()->create()->id]);
    $payload = ['hours' => [1 => ['08:00']], 'capacity' => 2, 'window_days' => 5];

    $this->actingAs($staff)->put(route('admin.ppdb.waves.interview.update', $this->wave), $payload)->assertForbidden();

    $this->wave->forceFill(['announced_at' => now()])->save();
    $this->actingAs($this->admin)->put(route('admin.ppdb.waves.interview.update', $this->wave), $payload)
        ->assertSessionHasErrors('hours');
});

test('dashboard ppdb mengirim ringkasan angka dan peserta per tanggal lalu dapat diekspor', function (): void {
    $passed = settingsApplicant($this->wave, 'S-1');
    $other = settingsApplicant($this->wave, 'S-2', 'P');
    $later = settingsApplicant($this->wave, 'S-3');
    settingsApplicant($this->wave, 'S-4');
    $this->service->book($passed, '2027-01-04', '09:00', $this->admin);
    $this->service->book($other, '2027-01-04', '08:00', $this->admin);
    $this->service->book($later, '2027-01-05', '08:00', $this->admin);
    $passed->forceFill(['decision' => 'passed'])->save();

    $this->actingAs($this->admin)->get(route('admin.ppdb.dashboard', ['wave' => $this->wave->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats', ['total' => 4, 'passed' => 1, 'booked' => 3, 'unassigned' => 1, 'interviewed' => 0])
            ->where('filters.date', '2027-01-04')
            ->has('sessions', 3)
            ->has('participants', 2)
            ->where('participants.0.registration_number', 'S-2')
            ->where('participants.0.gender', 'P')
            ->where('participants.0.starts_at', '2027-01-04T08:00:00+08:00')
            ->where('participants.1.registration_number', 'S-1')
            ->where('yearName', $this->wave->academicYear->name)
            ->where('interviewWaves.0.id', $this->wave->id)
            ->where('interviewWaves.0.settings.capacity', 2));

    $this->actingAs($this->admin)->get(route('admin.ppdb.dashboard', ['wave' => $this->wave->id, 'date' => '2027-01-05']))
        ->assertInertia(fn (Assert $page) => $page->has('participants', 1)->where('participants.0.registration_number', 'S-3'));

    $this->actingAs($this->admin)->get(route('admin.ppdb.dashboard', ['wave' => $this->wave->id, 'export' => 'excel']))
        ->assertOk()
        ->assertHeader('content-disposition');
});

test('dashboard ppdb merangkum semua unit dalam tahun ajaran tanpa memilih gelombang', function (): void {
    $otherUnit = Unit::factory()->create(['code' => 'RA']);
    $otherWave = PpdbWave::query()->create([
        'unit_id' => $otherUnit->id, 'academic_year_id' => $this->wave->academic_year_id,
        'name' => 'Gelombang RA', 'quota' => 10, 'form_fee' => 0, 'is_active' => true,
    ]);
    $this->service->configureFlow($otherWave, PpdbFlow::Staged, CarbonImmutable::now()->addDays(2), $this->admin);
    $this->service->book(settingsApplicant($this->wave, 'MI-1'), '2027-01-04', '08:00', $this->admin);
    $this->service->book(settingsApplicant($otherWave, 'RA-1', 'P'), '2027-01-04', '08:00', $this->admin);
    settingsApplicant($otherWave, 'RA-2');
    PpdbWave::query()->create([
        'unit_id' => $otherUnit->id, 'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2029-07-01'])->id,
        'name' => 'Tahun lain', 'quota' => 10, 'form_fee' => 0, 'is_active' => true,
    ]);

    $this->actingAs($this->admin)->get(route('admin.ppdb.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.year', $this->wave->academic_year_id)
            ->where('filters.wave', null)
            ->has('waves', 2)
            ->where('stats', ['total' => 3, 'passed' => 0, 'booked' => 2, 'unassigned' => 1, 'interviewed' => 0])
            ->has('participants', 2)
            ->has('interviewWaves', 2));

    $staff = User::factory()->create();
    $staff->assignRole(Role::UnitHead->value);
    $staff->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $staff->id, 'unit_id' => $otherUnit->id]);
    $this->actingAs($staff)->get(route('admin.ppdb.dashboard', ['unit_id' => $this->wave->unit_id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.unit_id', $otherUnit->id)
            ->has('waves', 1)
            ->where('stats.total', 2)
            ->has('participants', 1)
            ->where('participants.0.registration_number', 'RA-1'));
    $this->actingAs($staff)->get(route('admin.ppdb.dashboard', ['wave' => $this->wave->id]))->assertNotFound();
});

test('dashboard ppdb tanpa gelombang tetap tampil dengan angka nol dan pengaturan bawaan', function (): void {
    PpdbWave::query()->delete();
    // Sabtu: tanggal terpilih maju ke Senin agar masuk strip Senin–Jumat.
    $this->travelTo(CarbonImmutable::parse('2027-01-09 10:00', 'Asia/Makassar'));

    $this->actingAs($this->admin)->get(route('admin.ppdb.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('years', [])
            ->where('stats.total', 0)->where('stats.booked', 0)
            ->where('sessions', [])->where('participants', [])
            ->where('filters.date', '2027-01-11')
            ->where('defaultInterview.capacity', config('ppdb.interview.capacity'))
            ->has('defaultInterview.hours.1'));
});

test('panitia menempatkan lewat ID sesi jam tetap tetap dibatasi kuota sesi yang lebih kecil', function (): void {
    $this->service->book(settingsApplicant($this->wave, 'K-1'), '2027-01-04', '08:00', $this->admin);
    $slot = PpdbSelectionSession::query()->sole();
    $slot->forceFill(['capacity' => 1])->save();

    expect(fn () => $this->service->place(settingsApplicant($this->wave, 'K-2'), $slot->fresh(), 'Ditempatkan panitia', $this->admin))
        ->toThrow(ValidationException::class, 'Kuota sesi sudah penuh. Pilih sesi lain.');
});
