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
use App\Models\SchoolHoliday;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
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
use Inertia\Testing\AssertableInertia as Assert;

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
    $start = CarbonImmutable::parse('2027-01-05 09:00', 'Asia/Makassar');
    $this->session = $this->service->save($this->wave, null, $start, $start->addHour(), true, $this->admin, 2);
    $this->otherSession = $this->service->save($this->wave, null, $start->addDay(), $start->addDay()->addHour(), true, $this->admin, 2);
    $this->applicant = bookingApplicant($this->wave, $this->student);
});

function bookingApplicant(PpdbWave $wave, User $user, string $status = PpdbApplicant::PAID): PpdbApplicant
{
    $applicant = new PpdbApplicant;
    $applicant->forceFill([
        'unit_id' => $wave->unit_id, 'ppdb_wave_id' => $wave->id,
        'registration_number' => 'BOOK-'.$user->id, 'name' => 'Pendaftar sesi', 'gender' => 'L',
        'status' => $status, 'user_id' => $user->id, 'fee_paid_at' => now(),
        'selection_attendance' => SelectionAttendance::Scheduled, 'decision' => 'pending',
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

test('pilihan terkunci dan pindah oleh panitia melepas kursi lama serta mencatat audit', function (): void {
    $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student);
    expect(fn () => $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student))
        ->toThrow(ValidationException::class, 'Jadwal sudah dipilih. Hubungi panitia untuk mengganti.');
    expect(AuditLog::query()->where('action', 'ppdb.session_booked')->count())->toBe(1);
    $this->service->reschedule($this->applicant, ['2027-01-06', '09:00'], 'Permintaan wali', $this->admin);
    expect($this->applicant->fresh()->selection_session_id)->toBe($this->otherSession->id)
        ->and($this->applicant->fresh()->selection_booked_at)->not->toBeNull()
        ->and($this->session->applicants()->count())->toBe(0);
    $second = bookingApplicant($this->wave, User::factory()->create());
    $this->service->book($second, '2027-01-05', '09:00', $this->admin);
    expect($second->fresh()->selection_session_id)->toBe($this->session->id);
});

test('perebutan kursi terakhir menolak permintaan berikutnya dan pindah gagal mempertahankan pilihan lama', function (): void {
    $first = bookingApplicant($this->wave, User::factory()->create());
    $second = bookingApplicant($this->wave, User::factory()->create());
    $this->service->book($first, '2027-01-04', '08:00', $this->admin);
    $portal = app(PpdbPortalService::class);
    expect($portal->selectionBooking($second)['days'][0]['slots'][0])
        ->toMatchArray(['status' => 'partial', 'booked_count' => 1, 'remaining' => 1])
        ->and($portal->selectionBooking($this->applicant)['days'][0]['slots'][0]['remaining'])->toBe(1);

    $this->service->book($second, '2027-01-04', '08:00', $this->admin);
    expect(fn () => $this->service->book($this->applicant, '2027-01-04', '08:00', $this->student))
        ->toThrow(ValidationException::class, 'Kuota sesi sudah penuh. Pilih sesi lain.');
    $slot = PpdbSelectionSession::query()->where('starts_at', '2027-01-04 08:00:00')->sole();
    expect($first->fresh()->selection_session_id)->toBe($slot->id)
        ->and($second->fresh()->selection_session_id)->toBe($slot->id)
        ->and($slot->capacity)->toBe(2)
        ->and($slot->ends_at->format('H:i'))->toBe('09:00')
        ->and($portal->selectionBooking($this->applicant)['days'][0]['slots'][0])
        ->toMatchArray(['status' => 'full', 'booked_count' => 2, 'remaining' => 0, 'bookable' => false]);

    $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student);
    expect(fn () => $this->service->reschedule($this->applicant, ['2027-01-04', '08:00'], 'Permintaan wali', $this->admin))
        ->toThrow(ValidationException::class, 'Kuota sesi sudah penuh. Pilih sesi lain.');
    expect($this->applicant->fresh()->selection_session_id)->toBe($this->session->id);
});

test('formulir belum lunas tidak dapat memilih sesi', function (): void {
    $this->applicant->forceFill(['status' => PpdbApplicant::REGISTERED])->save();
    expect(fn () => $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student))->toThrow(ValidationException::class);
});

test('pendaftar kedaluwarsa tidak dapat memilih atau mengganti sesi', function (): void {
    $this->wave->academicYear()->update(['starts_on' => '2027-01-01']);
    expect(fn () => $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student))
        ->toThrow(ValidationException::class);
    $this->applicant->forceFill(['selection_session_id' => $this->session->id])->save();
    expect(fn () => $this->service->reschedule($this->applicant, $this->otherSession, 'Alasan', $this->admin))
        ->toThrow(ValidationException::class);
});

test('tenggat gelombang tidak menghalangi pilihan dalam jendela pribadi', function (): void {
    $this->travelTo($this->wave->fresh()->selection_booking_deadline);
    $this->service->book($this->applicant, '2027-01-04', '09:00', $this->student);
    expect($this->applicant->fresh()->selection_session_id)->not->toBeNull();
});

test('beranda pendaftar mengirim lima hari dan rincian slot wawancara', function (): void {
    $this->actingAs($this->student)->get(route('student.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/portal/home')
            ->where('selection.booking_open', true)
            ->where('selection.locked', false)
            ->where('selection.current_session', null)
            ->has('selection.days', 5)
            ->where('selection.days.0.date', '2027-01-04')
            ->where('selection.days.0.slots.0', [
                'time' => '08:00',
                'starts_at' => '2027-01-04T08:00:00+08:00',
                'ends_at' => '2027-01-04T09:00:00+08:00',
                'capacity' => 2,
                'booked_count' => 0,
                'remaining' => 2,
                'status' => 'available',
                'bookable' => true,
            ])
            ->where('selection.days.4.date', '2027-01-08')
            ->has('selection.days.4.slots', 3));
});

test('portal pendaftar memvalidasi jendela dan jam tetap serta mengunci pilihan', function (): void {
    $url = route('student.portal.session.book');
    $this->actingAs($this->student);
    $this->post($url, ['date' => '2027-01-11', 'time' => '09:00'])->assertSessionHasErrors('date');
    $this->post($url, ['date' => '2027-01-08', 'time' => '11:00'])->assertSessionHasErrors('time');
    $this->post($url, ['date' => '2027-01-07', 'time' => '08:30'])->assertSessionHasErrors('time');
    $this->post($url, ['date' => '2027-01-08', 'time' => '10:00'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, ['date' => '2027-01-07', 'time' => '09:00'])
        ->assertSessionHasErrors(['session' => 'Jadwal sudah dipilih. Hubungi panitia untuk mengganti.']);
    expect($this->applicant->fresh()->selectionSession->starts_at->toDateTimeString())->toBe('2027-01-08 10:00:00');
});

test('sesi nonaktif sudah dimulai tanpa kuota atau beda gelombang ditolak', function (string $invalid): void {
    $this->service->book($this->applicant, '2027-01-06', '09:00', $this->student);
    match ($invalid) {
        'inactive' => $this->session->forceFill(['is_active' => false])->save(),
        'started' => $this->session->forceFill(['starts_at' => now()])->save(),
        'capacity' => $this->session->forceFill(['capacity' => null])->save(),
        'wave' => $this->session->forceFill(['ppdb_wave_id' => bookingOtherWave($this->wave)->id])->save(),
    };
    expect(fn () => $this->service->reschedule($this->applicant, $this->session, 'Jadwal pengganti', $this->admin))
        ->toThrow(ValidationException::class);
    expect($this->applicant->fresh()->selection_session_id)->toBe($this->otherSession->id);
})->with(['inactive', 'started', 'capacity', 'wave']);

test('pemilik lain dan panitia tanpa cakupan unit tidak dapat memesan atau mencatat kehadiran', function (): void {
    $other = User::factory()->create();
    $other->assignRole(Role::Student->value);
    expect(fn () => $this->service->book($this->applicant, '2027-01-05', '09:00', $other))->toThrow(ModelNotFoundException::class);
    expect(fn () => $this->service->recordAttendance($this->applicant, SelectionAttendance::Absent, $other))->toThrow(AuthorizationException::class);
});

test('kuota hanya boleh bilangan positif dan tidak boleh diturunkan di bawah jumlah peserta', function (): void {
    $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student);
    foreach ([0, -1] as $capacity) {
        expect(fn () => $this->service->save($this->wave, $this->session, $this->session->starts_at, $this->session->ends_at, true, $this->admin, $capacity))->toThrow(ValidationException::class);
    }
    $this->service->save($this->wave, $this->session, $this->session->starts_at, $this->session->ends_at, true, $this->admin, 2);
    $second = bookingApplicant($this->wave, User::factory()->create());
    $this->service->book($second, '2027-01-05', '09:00', $this->admin);
    expect(fn () => $this->service->save($this->wave, $this->session, $this->session->starts_at, $this->session->ends_at, true, $this->admin, 1))->toThrow(ValidationException::class);
});

test('tidak hadir tetap dapat dijadwalkan ulang panitia setelah tenggat dengan alasan dan audit', function (): void {
    $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student);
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
    $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student);
    expect(fn () => $this->service->recordAttendance($this->applicant, SelectionAttendance::Present, $this->admin))->toThrow(ValidationException::class);
    $this->travelTo($this->session->starts_at);
    $this->service->recordAttendance($this->applicant, SelectionAttendance::Present, $this->admin);
    expect($this->applicant->fresh()->selection_attended_at)->not->toBeNull();
    expect(fn () => $this->service->recordAttendance($this->applicant, SelectionAttendance::Absent, $this->student))->toThrow(AuthorizationException::class);
});

test('command tidak menggugurkan pendaftar yang melewati jendela dan tidak mengubah riwayat', function (): void {
    $historical = bookingApplicant($this->wave, User::factory()->create());
    $historical->forceFill(['disqualified_at' => now()])->save();
    $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00', 'Asia/Makassar'));
    $this->artisan('ppdb:disqualify-unbooked')->assertSuccessful();
    $this->artisan('ppdb:disqualify-unbooked')->assertSuccessful();
    expect($this->applicant->fresh()->disqualified_at)->toBeNull()
        ->and($this->applicant->fresh()->decision)->toBe('pending')
        ->and($historical->fresh()->disqualified_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'ppdb.disqualified')->count())->toBe(0);
    Notification::assertNothingSent();
});

test('panitia menempatkan dan memindah ke slot di luar jendela dengan alasan dan audit', function (): void {
    $place = route('admin.ppdb.applicants.session.place', $this->applicant);
    $move = route('admin.ppdb.applicants.session.reschedule', $this->applicant);
    $slot = ['date' => '2027-01-11', 'time' => '10:00'];
    $this->post($place, $slot)->assertRedirect(route('login'));
    $this->actingAs($this->student)->post($place, $slot + ['reason' => 'Permintaan wali'])->assertForbidden();
    $this->actingAs($this->admin)->post($place, $slot)->assertSessionHasErrors('reason');
    SchoolHoliday::query()->create(['unit_id' => $this->wave->unit_id, 'holiday_date' => '2027-01-12', 'title' => 'Libur unit', 'is_day_off' => true]);
    $this->post($place, ['date' => '2027-01-12', 'time' => '10:00', 'reason' => 'Permintaan wali'])->assertSessionHasErrors('date');
    $this->post($move, $slot + ['reason' => 'Permintaan wali'])->assertSessionHasErrors('session');
    $this->post($place, $slot + ['reason' => 'Permintaan wali'])->assertRedirect()->assertSessionHasNoErrors();
    $placed = $this->applicant->fresh()->selection_session_id;
    expect(AuditLog::query()->where('action', 'ppdb.session_placed')->sole()->after)
        ->toMatchArray(['reason' => 'Permintaan wali', 'selection_session_id' => $placed]);
    $this->post($place, $slot + ['reason' => 'Jadwal baru'])->assertSessionHasErrors('session');
    $this->post($move, ['date' => '2027-01-13', 'time' => '11:00', 'reason' => 'Menyesuaikan jadwal wali'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $audit = AuditLog::query()->where('action', 'ppdb.session_rescheduled')->sole();
    expect($audit->before['selection_session_id'])->toBe($placed)
        ->and($audit->after['reason'])->toBe('Menyesuaikan jadwal wali')
        ->and($this->applicant->fresh()->selectionSession->starts_at->toDateTimeString())->toBe('2027-01-13 11:00:00');
});

test('pendaftar gugur ditolak dari penilaian konversi pembayaran baru dan pemesanan', function (): void {
    $this->applicant->forceFill(['disqualified_at' => now()])->save();
    expect(fn () => app(PpdbService::class)->score($this->applicant, 90, 90, 'passed', null, $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student))->toThrow(ValidationException::class);
    expect(fn () => app(PpdbService::class)->convert([$this->applicant->id], null, $this->admin))->toThrow(ValidationException::class);
    $this->applicant->forceFill(['status' => PpdbApplicant::REGISTERED])->save();
    expect(fn () => app(PpdbService::class)->pay($this->applicant, 1, $this->admin))->toThrow(ValidationException::class);
    expect(fn () => app(PaymentOrderService::class)->createForPpdb($this->applicant))->toThrow(ValidationException::class);
    expect(fn () => app(PpdbService::class)->deleteApplicant($this->applicant, 'Alasan uji', $this->admin))->toThrow(ValidationException::class);
});

test('reschedule tetap mematuhi kuota dan mencatat alasan serta pilihan sebelumnya', function (): void {
    $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student);
    $second = bookingApplicant($this->wave, User::factory()->create());
    $this->service->book($second, '2027-01-06', '09:00', $this->admin);
    $third = bookingApplicant($this->wave, User::factory()->create());
    $this->service->book($third, '2027-01-06', '09:00', $this->admin);
    $this->travelTo($this->wave->fresh()->selection_booking_deadline);
    expect(fn () => $this->service->reschedule($this->applicant, $this->otherSession, 'Jadwal pengganti', $this->admin))->toThrow(ValidationException::class);
    expect($this->applicant->fresh()->selection_session_id)->toBe($this->session->id);
    $this->service->reschedule($third, ['2027-01-07', '09:00'], 'Membebaskan kuota', $this->admin);
    $this->service->reschedule($this->applicant, $this->otherSession, 'Jadwal pengganti', $this->admin);
    $audit = AuditLog::query()->where('action', 'ppdb.session_rescheduled')->where('subject_id', $this->applicant->id)->sole();
    expect($audit->before['selection_session_id'])->toBe($this->session->id)
        ->and($audit->after['reason'])->toBe('Jadwal pengganti');
});

test('staf unit lain tidak dapat menjadwalkan ulang atau mencatat kehadiran', function (): void {
    $staff = User::factory()->create();
    $staff->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $staff->id, 'unit_id' => Unit::factory()->create()->id]);
    $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student);
    expect(fn () => $this->service->reschedule($this->applicant, $this->otherSession, 'Pengganti', $staff))->toThrow(AuthorizationException::class);
    expect(fn () => $this->service->recordAttendance($this->applicant, SelectionAttendance::Absent, $staff))->toThrow(AuthorizationException::class);
});

test('riwayat sesi dan gugur tidak dapat dipindahkan ke gelombang lain', function (): void {
    $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student);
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
    expect(fn () => $this->service->book($this->applicant, '2027-01-05', '09:00', $this->student))->toThrow(ValidationException::class);
})->with(['legacy', 'scored', 'converted', 'announced']);
