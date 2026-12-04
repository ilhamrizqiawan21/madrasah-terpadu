<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Enums\SelectionAttendance;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\PpdbStatusNotification;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbSelectionSessionService;
use App\Services\Ppdb\PpdbService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00:00', 'Asia/Makassar'));
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->student = User::factory()->create();
    $this->student->assignRole(Role::Student->value);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => Unit::factory()->create()->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2028-07-01'])->id,
        'name' => 'Seleksi', 'quota' => 20, 'form_fee' => 100000, 'is_active' => true,
    ]);
    $this->service = app(PpdbSelectionSessionService::class);
    $this->service->configureFlow($this->wave, PpdbFlow::Staged, CarbonImmutable::now()->addDays(2), $this->admin);
    $start = CarbonImmutable::now()->addDays(4);
    $this->session = $this->service->save($this->wave, null, $start, $start->addHour(), true, $this->admin, 1);
    $this->otherSession = $this->service->save($this->wave, null, $start->addDay(), $start->addDay()->addHour(), true, $this->admin, 1);
    $this->applicant = bookingApplicant($this->wave, $this->student);
});

function bookingApplicant(PpdbWave $wave, User $user, string $status = PpdbApplicant::PAID): PpdbApplicant
{
    $applicant = new PpdbApplicant;
    $applicant->forceFill([
        'unit_id' => $wave->unit_id, 'ppdb_wave_id' => $wave->id,
        'registration_number' => 'BOOK-'.$user->id, 'name' => 'Pendaftar sesi', 'gender' => 'L',
        'status' => $status, 'user_id' => $user->id,
    ])->save();

    return $applicant;
}

function bookingOtherWave(PpdbWave $wave): PpdbWave
{
    $other = $wave->replicate();
    $other->name = 'Gelombang lain';
    $other->save();

    return $other;
}

test('pilih dan ganti sesi menyimpan waktu audit serta melepas kuota sesi lama', function (): void {
    $this->service->book($this->applicant, $this->session, $this->student);
    $this->service->book($this->applicant, $this->session, $this->student);
    expect(AuditLog::query()->where('action', 'ppdb.session_booked')->count())->toBe(1);
    $this->service->book($this->applicant, $this->otherSession, $this->student);
    expect($this->applicant->fresh()->selection_session_id)->toBe($this->otherSession->id)
        ->and($this->applicant->fresh()->selection_booked_at)->not->toBeNull();
    $second = bookingApplicant($this->wave, User::factory()->create());
    $this->service->book($second, $this->session, $this->admin);
    expect($second->fresh()->selection_session_id)->toBe($this->session->id);
});

test('kuota penuh menolak peserta berikutnya dan pergantian gagal mempertahankan pilihan lama', function (): void {
    $this->service->book($this->applicant, $this->session, $this->student);
    $second = bookingApplicant($this->wave, User::factory()->create());
    $this->service->book($second, $this->otherSession, $this->admin);
    expect(fn () => $this->service->book($second, $this->session, $this->admin))->toThrow(ValidationException::class);
    expect($second->fresh()->selection_session_id)->toBe($this->otherSession->id);
});

test('formulir belum lunas tidak dapat memilih sesi', function (): void {
    $this->applicant->forceFill(['status' => PpdbApplicant::REGISTERED])->save();
    expect(fn () => $this->service->book($this->applicant, $this->session, $this->student))->toThrow(ValidationException::class);
});

test('pendaftar kedaluwarsa tidak dapat memilih atau mengganti sesi', function (): void {
    $this->wave->academicYear()->update(['starts_on' => '2027-01-01']);
    expect(fn () => $this->service->book($this->applicant, $this->session, $this->student))
        ->toThrow(ValidationException::class);
    $this->applicant->forceFill(['selection_session_id' => $this->session->id])->save();
    expect(fn () => $this->service->reschedule($this->applicant, $this->otherSession, 'Alasan', $this->admin))
        ->toThrow(ValidationException::class);
});

test('tenggat inklusif ditegakkan server saat memilih maupun mengganti sesi', function (bool $alreadyBooked): void {
    if ($alreadyBooked) {
        $this->service->book($this->applicant, $this->session, $this->student);
    }
    $this->travelTo($this->wave->fresh()->selection_booking_deadline);
    expect(fn () => $this->service->book($this->applicant, $this->otherSession, $this->student))->toThrow(ValidationException::class);
})->with([false, true]);

test('sesi nonaktif sudah dimulai tanpa kuota atau beda gelombang ditolak', function (string $invalid): void {
    match ($invalid) {
        'inactive' => $this->session->forceFill(['is_active' => false])->save(),
        'started' => $this->session->forceFill(['starts_at' => now()])->save(),
        'capacity' => $this->session->forceFill(['capacity' => null])->save(),
        'wave' => $this->session->forceFill(['ppdb_wave_id' => bookingOtherWave($this->wave)->id])->save(),
    };
    expect(fn () => $this->service->book($this->applicant, $this->session, $this->student))->toThrow(ValidationException::class);
})->with(['inactive', 'started', 'capacity', 'wave']);

test('pemilik lain dan panitia tanpa cakupan unit tidak dapat memesan atau mencatat kehadiran', function (): void {
    $other = User::factory()->create();
    $other->assignRole(Role::Student->value);
    expect(fn () => $this->service->book($this->applicant, $this->session, $other))->toThrow(ModelNotFoundException::class);
    expect(fn () => $this->service->recordAttendance($this->applicant, SelectionAttendance::Absent, $other))->toThrow(AuthorizationException::class);
});

test('kuota hanya boleh bilangan positif dan tidak boleh diturunkan di bawah jumlah peserta', function (): void {
    $this->service->book($this->applicant, $this->session, $this->student);
    foreach ([0, -1] as $capacity) {
        expect(fn () => $this->service->save($this->wave, $this->session, $this->session->starts_at, $this->session->ends_at, true, $this->admin, $capacity))->toThrow(ValidationException::class);
    }
    $this->service->save($this->wave, $this->session, $this->session->starts_at, $this->session->ends_at, true, $this->admin, 2);
    $second = bookingApplicant($this->wave, User::factory()->create());
    $this->service->book($second, $this->session, $this->admin);
    expect(fn () => $this->service->save($this->wave, $this->session, $this->session->starts_at, $this->session->ends_at, true, $this->admin, 1))->toThrow(ValidationException::class);
});

test('tidak hadir tetap dapat dijadwalkan ulang panitia setelah tenggat dengan alasan dan audit', function (): void {
    $this->service->book($this->applicant, $this->session, $this->student);
    $this->travelTo($this->session->ends_at);
    $this->service->recordAttendance($this->applicant, SelectionAttendance::Absent, $this->admin);
    $this->artisan('ppdb:disqualify-unbooked')->assertSuccessful();
    expect($this->applicant->fresh()->disqualified_at)->toBeNull();
    expect(fn () => $this->service->reschedule($this->applicant, $this->otherSession, '', $this->admin))->toThrow(ValidationException::class);
    $this->service->reschedule($this->applicant, $this->otherSession, 'Jadwal pengganti wawancara', $this->admin);
    expect($this->applicant->fresh()->selection_session_id)->toBe($this->otherSession->id)
        ->and($this->applicant->fresh()->selection_attendance)->toBe(SelectionAttendance::Scheduled)
        ->and(AuditLog::query()->where('action', 'ppdb.session_rescheduled')->exists())->toBeTrue();
});

test('kehadiran hanya dicatat setelah sesi dimulai dan tidak dapat diubah oleh siswa', function (): void {
    $this->service->book($this->applicant, $this->session, $this->student);
    expect(fn () => $this->service->recordAttendance($this->applicant, SelectionAttendance::Present, $this->admin))->toThrow(ValidationException::class);
    $this->travelTo($this->session->starts_at);
    $this->service->recordAttendance($this->applicant, SelectionAttendance::Present, $this->admin);
    expect($this->applicant->fresh()->selection_attended_at)->not->toBeNull();
    expect(fn () => $this->service->recordAttendance($this->applicant, SelectionAttendance::Absent, $this->student))->toThrow(AuthorizationException::class);
});

test('command gugur idempoten hanya memproses flow baru tanpa pilihan sesudah tenggat', function (): void {
    $legacy = bookingOtherWave($this->wave);
    $legacy->forceFill(['flow' => PpdbFlow::Legacy])->save();
    $old = bookingApplicant($legacy, User::factory()->create());
    $this->artisan('ppdb:disqualify-unbooked')->assertSuccessful();
    expect($this->applicant->fresh()->disqualified_at)->toBeNull();
    $this->travelTo($this->wave->fresh()->selection_booking_deadline);
    $this->artisan('ppdb:disqualify-unbooked')->assertSuccessful();
    $this->artisan('ppdb:disqualify-unbooked')->assertSuccessful();
    expect($this->applicant->fresh()->disqualified_at)->not->toBeNull()
        ->and($this->applicant->fresh()->decision)->toBe('pending')
        ->and($old->fresh()->disqualified_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'ppdb.disqualified')->count())->toBe(1);
    Notification::assertSentToTimes($this->student, PpdbStatusNotification::class, 1);
    app(PpdbPortalService::class)->announceWave($this->wave, false, null, $this->admin);
    expect($this->wave->fresh()->announced_at)->not->toBeNull();
});

test('pendaftar gugur ditolak dari penilaian konversi pembayaran baru dan pemesanan', function (): void {
    $this->applicant->forceFill(['disqualified_at' => now()])->save();
    expect(fn () => app(PpdbService::class)->score($this->applicant, 90, 90, 'passed', null, $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $this->service->book($this->applicant, $this->session, $this->student))->toThrow(ValidationException::class);
    expect(fn () => app(PpdbService::class)->convert([$this->applicant->id], null, $this->admin))->toThrow(ValidationException::class);
    $this->applicant->forceFill(['status' => PpdbApplicant::REGISTERED])->save();
    expect(fn () => app(PpdbService::class)->pay($this->applicant, 1, $this->admin))->toThrow(ValidationException::class);
    expect(fn () => app(PaymentOrderService::class)->createForPpdb($this->applicant))->toThrow(ValidationException::class);
    expect(fn () => app(PpdbService::class)->deleteApplicant($this->applicant, $this->admin))->toThrow(ValidationException::class);
});

test('reschedule tetap mematuhi kuota dan mencatat alasan serta pilihan sebelumnya', function (): void {
    $this->service->book($this->applicant, $this->session, $this->student);
    $second = bookingApplicant($this->wave, User::factory()->create());
    $this->service->book($second, $this->otherSession, $this->admin);
    $this->travelTo($this->wave->fresh()->selection_booking_deadline);
    expect(fn () => $this->service->reschedule($this->applicant, $this->otherSession, 'Jadwal pengganti', $this->admin))->toThrow(ValidationException::class);
    expect($this->applicant->fresh()->selection_session_id)->toBe($this->session->id);
    $this->service->save($this->wave, $this->otherSession, $this->otherSession->starts_at, $this->otherSession->ends_at, true, $this->admin, 2);
    $this->service->reschedule($this->applicant, $this->otherSession, 'Jadwal pengganti', $this->admin);
    $audit = AuditLog::query()->where('action', 'ppdb.session_rescheduled')->sole();
    expect($audit->before['selection_session_id'])->toBe($this->session->id)
        ->and($audit->after['reason'])->toBe('Jadwal pengganti');
});

test('staf unit lain tidak dapat menjadwalkan ulang atau mencatat kehadiran', function (): void {
    $staff = User::factory()->create();
    $staff->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $staff->id, 'unit_id' => Unit::factory()->create()->id]);
    $this->service->book($this->applicant, $this->session, $this->student);
    expect(fn () => $this->service->reschedule($this->applicant, $this->otherSession, 'Pengganti', $staff))->toThrow(AuthorizationException::class);
    expect(fn () => $this->service->recordAttendance($this->applicant, SelectionAttendance::Absent, $staff))->toThrow(AuthorizationException::class);
});

test('riwayat sesi dan gugur tidak dapat dipindahkan ke gelombang lain', function (): void {
    $this->service->book($this->applicant, $this->session, $this->student);
    $other = bookingOtherWave($this->wave);
    expect(fn () => app(PpdbService::class)->saveApplicant($this->applicant, ['ppdb_wave_id' => $other->id], null, $this->admin))->toThrow(ValidationException::class);
    expect($this->applicant->fresh()->ppdb_wave_id)->toBe($this->wave->id);
});

test('gelombang lama dan pendaftaran yang sudah dinilai atau dikonversi tidak dapat memesan sesi', function (string $state): void {
    match ($state) {
        'legacy' => $this->wave->forceFill(['flow' => PpdbFlow::Legacy])->save(),
        'scored' => $this->applicant->forceFill(['decision' => 'passed'])->save(),
        'converted' => $this->applicant->forceFill(['status' => PpdbApplicant::CONVERTED])->save(),
        'announced' => $this->wave->forceFill(['announced_at' => now()])->save(),
    };
    expect(fn () => $this->service->book($this->applicant, $this->session, $this->student))->toThrow(ValidationException::class);
})->with(['legacy', 'scored', 'converted', 'announced']);
