<?php

declare(strict_types=1);

use App\Enums\GuardianRelation;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Enums\SelectionAttendance;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\PpdbStatusNotification;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbReregistrationPolicy;
use App\Services\Ppdb\PpdbService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
| ADR-060: hasil seleksi gelombang bertahap diumumkan per pendaftar saat panitia memutuskan.
*/

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Makassar'));
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => Unit::factory()->create()->id, 'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2027-07-01'])->id,
        'name' => 'Gelombang 1', 'quota' => 10, 'form_fee' => 100000, 'flow' => PpdbFlow::Staged, 'is_active' => true,
    ]);
    app(PpdbEntranceBillService::class)->configureComponents($this->wave, [
        'L' => [['name' => 'Uang pembangunan', 'amount' => 2000000], ['name' => 'Seragam', 'amount' => 500000]],
        'P' => [['name' => 'Uang pembangunan', 'amount' => 2000000], ['name' => 'Seragam', 'amount' => 300000]],
    ], $this->admin);
    $this->make = function (string $number, array $attributes = []): PpdbApplicant {
        $user = User::factory()->create();
        $user->assignRole(Role::Student->value);
        $applicant = new PpdbApplicant;
        $applicant->forceFill([
            'unit_id' => $this->wave->unit_id, 'ppdb_wave_id' => $this->wave->id, 'registration_number' => $number,
            'name' => 'Pendaftar '.$number, 'gender' => 'L', 'status' => PpdbApplicant::PAID, 'fee_paid_at' => now(),
            'decision' => 'pending', 'user_id' => $user->id, ...$attributes,
        ])->save();

        return $applicant;
    };
});

test('lulus sebelum tanggal wawancara langsung tampil di portal dengan tagihan dan tenggat sendiri', function (): void {
    $applicant = ($this->make)('MI-0010');

    $this->actingAs($this->admin)->put(route('admin.ppdb.selection.score', $applicant), ['decision' => 'passed'])->assertSessionHasNoErrors();

    $fresh = $applicant->fresh();
    $bill = $fresh->entranceBill;
    expect($fresh->result_announced_at)->not->toBeNull()
        ->and($fresh->isResultAnnounced())->toBeTrue()
        ->and($this->wave->fresh()->announced_at)->toBeNull()
        ->and($bill->amount)->toBe(2500000)
        ->and($bill->entrance_lines)->toBe([['name' => 'Uang pembangunan', 'amount' => 2000000], ['name' => 'Seragam', 'amount' => 500000]])
        ->and($bill->due_at->setTimezone('Asia/Makassar')->format('Y-m-d H:i'))->toBe('2027-01-05 23:59')
        ->and(AuditLog::query()->where('action', 'ppdb.result_announced')->count())->toBe(1);
    Notification::assertSentTo($fresh->user, PpdbStatusNotification::class);

    $this->actingAs($fresh->user)->get(route('student.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('applicant.access.announcements', true)
        ->where('summary.timeline.2.state', 'skip')
        ->where('summary.timeline.3.state', 'skip')
        ->where('summary.timeline.5.state', 'now'));

    $this->actingAs($fresh->user)->get(route('student.home'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.timeline', static function (Collection|array $timeline): bool {
            $timeline = $timeline instanceof Collection ? $timeline->all() : $timeline;

            return count(array_filter(
                $timeline,
                static fn (array $step): bool => $step['state'] === 'now',
            )) === 1;
        }));
    $this->actingAs($fresh->user)->get(route('student.portal.announcements'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('selection.decision', 'passed'));

    // Simpan ulang dengan keputusan sama tidak menerbitkan tagihan atau notifikasi baru.
    $this->actingAs($this->admin)->put(route('admin.ppdb.selection.score', $applicant), ['decision' => 'passed', 'interview_score' => 90])->assertSessionHasNoErrors();
    expect(PpdbEntranceBill::query()->count())->toBe(1);
    Notification::assertSentToTimes($fresh->user, PpdbStatusNotification::class, 1);
});

test('beranda wali memakai tahap aktif yang sama dan menampilkan tagihan daftar ulang terbuka', function (): void {
    config()->set('services.midtrans.server_key', '');
    config()->set('services.midtrans.client_key', '');
    $guardianUser = User::factory()->create(['username' => '081255550123']);
    $guardianUser->assignRole(Role::Guardian->value);
    Guardian::query()->create([
        'user_id' => $guardianUser->id,
        'name' => 'Wali Pendaftar',
        'phone' => '081255550123',
        'relation' => GuardianRelation::Father,
    ]);
    $applicant = ($this->make)('WALI-1', ['parent_phone' => '081255550123']);

    app(PpdbService::class)->score($applicant, null, null, 'passed', null, $this->admin);

    $this->actingAs($guardianUser)->get(route('guardian.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('ppdbApplicants.0.current_step.title', 'Pembayaran uang pangkal')
        ->where('ppdbApplicants.0.reregistration_bill.amount', 2500000)
        ->where('ppdbApplicants.0.reregistration_bill.can_pay', false)
        ->where('ppdbApplicants.0.reregistration_bill.due_at', '2027-01-05T23:59:59+08:00'));
});

test('pendaftar dengan sesi tidak hadir yang diluluskan tetap menandai seleksi selesai', function (): void {
    $session = PpdbSelectionSession::query()->create([
        'ppdb_wave_id' => $this->wave->id,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHour(),
        'capacity' => 10,
    ]);
    $applicant = ($this->make)('MI-0011', [
        'selection_session_id' => $session->id,
        'selection_attendance' => SelectionAttendance::Absent,
    ]);

    $this->actingAs($this->admin)->put(route('admin.ppdb.selection.score', $applicant), ['decision' => 'passed'])->assertSessionHasNoErrors();

    $this->actingAs($applicant->fresh()->user)->get(route('student.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.timeline.2.state', 'done')
        ->where('summary.timeline.3.state', 'done')
        ->where('summary.timeline.3.meta', 'Sudah dinilai panitia')
        ->where('summary.timeline', static function (Collection|array $timeline): bool {
            $timeline = $timeline instanceof Collection ? $timeline->all() : $timeline;

            return count(array_filter(
                $timeline,
                static fn (array $step): bool => $step['state'] === 'now',
            )) === 1;
        }));
});

test('panitia meluluskan beberapa pendaftar sekaligus dan semuanya langsung diumumkan', function (): void {
    $a = ($this->make)('A-1');
    $b = ($this->make)('A-2', ['gender' => 'P']);
    $c = ($this->make)('A-3');

    $this->actingAs($this->admin)->post(route('admin.ppdb.selection.decide-many'), [
        'applicant_ids' => [$a->id, $b->id], 'decision' => 'passed',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.ppdb.selection.decide-many'), [
        'applicant_ids' => [$c->id], 'decision' => 'failed',
    ])->assertSessionHasNoErrors();

    expect($a->fresh()->decision)->toBe('passed')->and($a->fresh()->entranceBill->amount)->toBe(2500000)
        ->and($b->fresh()->entranceBill->amount)->toBe(2300000)
        ->and($c->fresh()->decision)->toBe('failed')->and($c->fresh()->result_announced_at)->not->toBeNull()
        ->and($c->fresh()->entranceBill)->toBeNull();
    $this->actingAs($c->fresh()->user)->get(route('student.portal.announcements'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('selection.decision', 'failed'));
});

test('pendaftar yang sudah lulus sebelum fitur ini diumumkan lewat keputusan massal', function (): void {
    $before = ($this->make)('MI-0010', ['decision' => 'passed']);
    $failed = ($this->make)('MI-0012', ['decision' => 'failed']);

    $this->actingAs($this->admin)->post(route('admin.ppdb.selection.decide-many'), ['applicant_ids' => [$before->id], 'decision' => 'passed'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.ppdb.selection.decide-many'), ['applicant_ids' => [$failed->id], 'decision' => 'failed'])->assertSessionHasNoErrors();

    expect($before->fresh()->result_announced_at)->not->toBeNull()->and($before->fresh()->entranceBill->amount)->toBe(2500000)
        ->and($failed->fresh()->result_announced_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'ppdb.result_announced')->count())->toBe(2);

    // Mengulang setelah diumumkan tidak menerbitkan apa pun lagi.
    $this->actingAs($this->admin)->post(route('admin.ppdb.selection.decide-many'), ['applicant_ids' => [$before->id], 'decision' => 'passed'])->assertSessionHasNoErrors();
    expect(PpdbEntranceBill::query()->count())->toBe(1);
    Notification::assertSentToTimes($before->user, PpdbStatusNotification::class, 1);
});

test('keputusan massal semua atau tidak sama sekali dan menyebut nama yang gagal', function (): void {
    $this->wave->update(['quota' => 2]);
    $ids = [($this->make)('Q-1')->id, ($this->make)('Q-2')->id, ($this->make)('Q-3')->id];

    $this->actingAs($this->admin)->post(route('admin.ppdb.selection.decide-many'), ['applicant_ids' => $ids, 'decision' => 'passed'])
        ->assertSessionHasErrors(['applicant_ids' => 'Pendaftar Q-3 (Q-3): Kuota gelombang Gelombang 1 (2 siswa) sudah penuh.']);

    expect(PpdbApplicant::query()->where('decision', 'passed')->count())->toBe(0)
        ->and(PpdbApplicant::query()->whereNotNull('result_announced_at')->count())->toBe(0)
        ->and(PpdbEntranceBill::query()->count())->toBe(0);
    Notification::assertNothingSent();

    $unpaid = ($this->make)('U-1', ['status' => PpdbApplicant::REGISTERED, 'fee_paid_at' => null]);
    expect(fn () => app(PpdbService::class)->decideMany([$unpaid->id], 'passed', null, $this->admin))
        ->toThrow(ValidationException::class, 'Pendaftar U-1 (U-1): Pendaftar U-1 belum melunasi biaya formulir.');
});

test('panitia di unit lain tidak bisa memutuskan dan uang pangkal wajib diatur dulu', function (): void {
    $applicant = ($this->make)('X-1');
    $other = User::factory()->create();
    $other->assignRole(Role::Teacher->value);
    $this->actingAs($other)->post(route('admin.ppdb.selection.decide-many'), ['applicant_ids' => [$applicant->id], 'decision' => 'passed'])->assertForbidden();

    $this->wave->forceFill(['entrance_fee' => null, 'entrance_fee_male' => null, 'entrance_fee_female' => null, 'entrance_components' => null])->save();
    expect(fn () => app(PpdbService::class)->score($applicant, null, null, 'passed', null, $this->admin))
        ->toThrow(ValidationException::class, 'Atur uang pangkal gelombang');
    expect($applicant->fresh()->decision)->toBe('pending')->and($applicant->fresh()->result_announced_at)->toBeNull();
});

test('setelah diumumkan keputusan tidak kembali ke belum dinilai dan perubahan butuh alasan', function (): void {
    $applicant = ($this->make)('C-1');
    $service = app(PpdbService::class);
    $service->score($applicant, null, null, 'passed', null, $this->admin);

    expect(fn () => $service->score($applicant, null, null, 'pending', null, $this->admin))
        ->toThrow(ValidationException::class, 'tidak dapat dikembalikan');
    expect(fn () => $service->score($applicant, null, null, 'failed', null, $this->admin))
        ->toThrow(ValidationException::class, 'Alasan perubahan keputusan wajib diisi');

    $applicant->fresh()->entranceBill->forceFill(['paid_at' => now()])->save();
    expect(fn () => $service->score($applicant, null, null, 'failed', 'Salah input', $this->admin))
        ->toThrow(ValidationException::class, 'setelah ada order atau pelunasan uang pangkal');
});

test('koreksi tidak lulus menjadi lulus memberi tenggat satu bulan dari koreksi', function (): void {
    $applicant = ($this->make)('K-1');
    $service = app(PpdbService::class);
    $service->score($applicant, null, null, 'failed', null, $this->admin);

    $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Makassar'));
    $service->score($applicant, null, null, 'passed', 'Koreksi nilai wawancara', $this->admin);

    expect($applicant->fresh()->entranceBill->due_at->setTimezone('Asia/Makassar')->toDateString())->toBe('2027-01-20')
        ->and(AuditLog::query()->where('action', 'ppdb.decision_changed')->count())->toBe(1);
});

test('gelombang legacy tetap diumumkan per gelombang dan gelombang bertahap lama yang sudah diumumkan tetap terbaca', function (): void {
    $legacy = PpdbWave::query()->create([
        'unit_id' => $this->wave->unit_id, 'academic_year_id' => $this->wave->academic_year_id,
        'name' => 'Legacy', 'quota' => 10, 'form_fee' => 0, 'flow' => PpdbFlow::Legacy, 'is_active' => true,
    ]);
    $old = ($this->make)('L-1', ['ppdb_wave_id' => $legacy->id]);
    app(PpdbService::class)->score($old, 80, 80, 'passed', null, $this->admin);
    expect($old->fresh()->result_announced_at)->toBeNull()->and($old->fresh()->isResultAnnounced())->toBeFalse();

    $announcedStaged = ($this->make)('S-1', ['decision' => 'passed']);
    $this->wave->forceFill(['announced_at' => now()])->save();
    expect($announcedStaged->fresh()->isResultAnnounced())->toBeTrue();
});

test('jadwal wawancara tidak bisa dipilih lagi setelah hasil diumumkan', function (): void {
    $applicant = ($this->make)('J-1');
    app(PpdbService::class)->score($applicant, null, null, 'passed', null, $this->admin);

    $this->actingAs($applicant->fresh()->user)->get(route('student.home'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('selection.booking_open', false)->where('selection.finished', true));
});

test('batas akhir daftar ulang menggugurkan tagihan per pendaftar yang belum lunas', function (): void {
    $applicant = ($this->make)('G-1');
    app(PpdbService::class)->score($applicant, null, null, 'passed', null, $this->admin);
    $this->wave->forceFill(['reregistration_final_on' => '2026-12-31'])->save();

    $this->travelTo(CarbonImmutable::parse('2027-01-01 00:10:00', 'Asia/Makassar'));
    expect(app(PpdbReregistrationPolicy::class)->disqualifyOutstanding())->toBe(1)
        ->and($applicant->fresh()->disqualification_reason)->toBe(PpdbReregistrationPolicy::AFTER_DEADLINE);
});
