<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-31 10:00:00', 'Asia/Makassar'));
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
    $this->user = User::factory()->create();
    $this->user->assignRole(Role::Student->value);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => Unit::factory()->create()->id, 'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2030-07-01'])->id,
        'name' => 'Gelombang pangkal', 'quota' => 10, 'form_fee' => 100000, 'flow' => PpdbFlow::Staged,
        'is_active' => true,
    ]);
    $this->applicant = new PpdbApplicant;
    $this->applicant->forceFill([
        'unit_id' => $this->wave->unit_id, 'ppdb_wave_id' => $this->wave->id,
        'registration_number' => 'PANGKAL-1', 'name' => 'Pendaftar', 'gender' => 'L',
        'status' => PpdbApplicant::PAID, 'decision' => 'passed', 'user_id' => $this->user->id,
    ])->save();
    $this->bills = app(PpdbEntranceBillService::class);
    $this->portal = app(PpdbPortalService::class);
    $this->bills->configureFee($this->wave, 2500000, $this->admin);
});

test('uang pangkal mengikuti jenis kelamin dalam gelombang unit dan dibekukan saat pengumuman', function (): void {
    $this->bills->configureFee($this->wave, 2500000, $this->admin, 2000000, 2200000);
    $female = PpdbApplicant::query()->forceCreate([
        'unit_id' => $this->wave->unit_id, 'ppdb_wave_id' => $this->wave->id,
        'registration_number' => 'PANGKAL-P', 'name' => 'Pendaftar Perempuan', 'gender' => 'P',
        'status' => PpdbApplicant::PAID, 'decision' => 'passed',
    ]);
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    expect($this->applicant->entranceBill()->firstOrFail()->amount)->toBe(2000000)
        ->and($female->entranceBill()->firstOrFail()->amount)->toBe(2200000);
});

test('gelombang kedaluwarsa tidak menerbitkan tagihan dan tetap dapat menyimpan pengumuman', function (): void {
    $this->wave->academicYear()->update(['starts_on' => '2027-01-31']);
    $this->wave->forceFill(['announced_at' => CarbonImmutable::now('Asia/Makassar')])->save();

    expect($this->wave->hasAcademicYearStarted())->toBeTrue()
        ->and($this->bills->issueForWave($this->wave, $this->admin))->toBe(0)
        ->and(PpdbEntranceBill::query()->count())->toBe(0);
});

test('kedaluwarsa dimulai tepat pada tanggal tahun ajaran dan tidak berlaku bagi pendaftar converted', function (): void {
    $this->wave->academicYear()->update(['starts_on' => '2027-02-01']);
    expect($this->applicant->isExpired())->toBeFalse();
    $this->travelTo(CarbonImmutable::parse('2027-02-01 00:00:00', 'Asia/Makassar'));
    expect($this->applicant->fresh()->isExpired())->toBeTrue();
    $this->applicant->forceFill(['status' => PpdbApplicant::CONVERTED])->save();
    expect($this->applicant->fresh()->isExpired())->toBeFalse();
});

test('tarif umum dipakai bila tarif gender tidak tersedia atau gender tidak dikenal', function (string $gender, ?int $male, ?int $female): void {
    $this->applicant->forceFill(['gender' => $gender])->save();
    $this->bills->configureFee($this->wave, 2500000, $this->admin, $male, $female);
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    expect($this->applicant->entranceBill()->firstOrFail()->amount)->toBe(2500000);
})->with([
    ['L', null, 2200000],
    ['P', 2000000, null],
    ['l', 2000000, 2200000],
    ['X', 2000000, 2200000],
]);

test('pengumuman pertama menerbitkan tagihan khusus pendaftar tanpa membuat siswa atau invoice', function (): void {
    $studentCount = Student::count();
    $invoiceCount = Invoice::count();
    expect($this->bills->forApplicant($this->applicant, $this->user))->toBeNull();
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    $bill = $this->bills->forApplicant($this->applicant, $this->user);
    expect($bill->amount)->toBe(2500000)
        ->and($bill->issued_at->format('Y-m-d H:i:s'))->toBe('2027-01-31 10:00:00')
        ->and($bill->due_at->format('Y-m-d H:i:s'))->toBe('2027-02-28 10:00:00')
        ->and($bill->paid_at)->toBeNull()
        ->and(Student::count())->toBe($studentCount)
        ->and(Invoice::count())->toBe($invoiceCount)
        ->and($this->applicant->fresh()->student_id)->toBeNull()
        ->and(AuditLog::query()->where('action', 'ppdb.entrance_bill_issued')->count())->toBe(1);
});

test('pengumuman ulang tidak mengubah nominal tenggat atau menggandakan tagihan', function (): void {
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    $this->travelTo(CarbonImmutable::now()->addDays(10));
    $this->portal->announceWave($this->wave, true, '2027-05-31', $this->admin);
    $bill = PpdbEntranceBill::query()->sole();
    expect($bill->due_at->format('Y-m-d H:i:s'))->toBe('2027-02-28 10:00:00')
        ->and($bill->amount)->toBe(2500000)
        ->and(AuditLog::query()->where('action', 'ppdb.entrance_bill_issued')->count())->toBe(1);
    expect(fn () => $this->bills->configureFee($this->wave, 3000000, $this->admin))->toThrow(ValidationException::class);
});

test('tenggat mengikuti bulan kalender WITA termasuk tahun kabisat', function (string $announcement, string $deadline): void {
    $this->travelTo(CarbonImmutable::parse($announcement, 'Asia/Makassar'));
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    expect(PpdbEntranceBill::query()->sole()->due_at->format('Y-m-d H:i:s'))->toBe($deadline);
})->with([
    ['2028-01-31 23:30:00', '2028-02-29 23:30:00'],
    ['2027-03-31 00:15:00', '2027-04-30 00:15:00'],
    ['2027-12-15 10:00:00', '2028-01-15 10:00:00'],
]);

test('lewat tenggat hanya ditandai tanpa mengubah kelulusan atau menggugurkan pendaftar', function (): void {
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    $bill = PpdbEntranceBill::query()->sole();
    $this->travelTo($bill->due_at);
    expect($bill->isOverdue())->toBeFalse();
    $this->travelTo($bill->due_at->addSecond());
    expect($bill->isOverdue())->toBeTrue()
        ->and($this->bills->forApplicant($this->applicant, $this->user)->id)->toBe($bill->id)
        ->and($this->applicant->fresh()->decision)->toBe('passed')
        ->and($this->applicant->fresh()->disqualified_at)->toBeNull();
});

test('konfirmasi daftar ulang bukan pelunasan uang pangkal', function (): void {
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    $this->portal->confirmReregistration($this->applicant, $this->user);
    expect($this->applicant->fresh()->reregistered_at)->not->toBeNull()
        ->and(PpdbEntranceBill::query()->sole()->paid_at)->toBeNull()
        ->and($this->applicant->fresh()->status)->toBe(PpdbApplicant::PAID);
});

test('tagihan hanya tersedia bagi pendaftar lulus setelah diumumkan pada flow baru', function (string $state): void {
    match ($state) {
        'failed' => $this->applicant->forceFill(['decision' => 'failed'])->save(),
        'disqualified' => $this->applicant->forceFill(['disqualified_at' => now()])->save(),
        'legacy' => $this->wave->forceFill(['flow' => PpdbFlow::Legacy])->save(),
    };
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    expect($this->bills->forApplicant($this->applicant, $this->user))->toBeNull()
        ->and(PpdbEntranceBill::count())->toBe(0);
})->with(['failed', 'disqualified', 'legacy']);

test('nominal belum diatur membatalkan pengumuman dan tidak menerbitkan tagihan', function (): void {
    $this->wave->forceFill(['entrance_fee' => null])->save();
    expect(fn () => $this->portal->announceWave($this->wave, false, null, $this->admin))->toThrow(ValidationException::class);
    expect($this->wave->fresh()->announced_at)->toBeNull()
        ->and(PpdbEntranceBill::count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'ppdb.wave_announced')->count())->toBe(0);
    Notification::assertNothingSent();
});

test('perubahan tidak lulus menjadi lulus memakai tenggat pengumuman pertama', function (): void {
    $this->applicant->forceFill(['decision' => 'failed'])->save();
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    $this->travelTo(CarbonImmutable::now()->addDays(40));
    app(PpdbService::class)->score($this->applicant, 90, 90, 'passed', 'Koreksi hasil wawancara', $this->admin);
    expect(PpdbEntranceBill::query()->sole()->due_at->format('Y-m-d H:i:s'))->toBe('2027-02-28 10:00:00')
        ->and(PpdbEntranceBill::query()->sole()->isOverdue())->toBeTrue();
});

test('keputusan yang ditarik menutup akses tagihan tanpa menghapus riwayat', function (): void {
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    app(PpdbService::class)->score($this->applicant, 60, 60, 'failed', 'Koreksi keputusan', $this->admin);
    expect($this->bills->forApplicant($this->applicant, $this->user))->toBeNull()
        ->and(PpdbEntranceBill::count())->toBe(1);
});

test('akun lain tidak dapat membaca tagihan dan panitia unit lain tidak dapat mengatur nominal', function (): void {
    $other = User::factory()->create();
    $other->assignRole(Role::Student->value);
    expect(fn () => $this->bills->forApplicant($this->applicant, $other))->toThrow(ModelNotFoundException::class);
    $other->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $other->id, 'unit_id' => Unit::factory()->create()->id]);
    expect(fn () => $this->bills->configureFee($this->wave, 3000000, $other))->toThrow(AuthorizationException::class);
    expect($this->wave->fresh()->entrance_fee)->toBe(2500000);
});

test('tagihan uang pangkal tersedia di respons tagihan siswa sesudah pengumuman', function (): void {
    $this->actingAs($this->user)->get(route('student.portal.billing'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('entranceBill', null));
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    $this->actingAs($this->user)->get(route('student.portal.billing'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('entranceBill.amount', 2500000)
        ->where('entranceBill.paid_at', null)
        ->where('entranceBill.overdue', false));
});

test('nominal dapat diatur panitia sebelum pengumuman dengan audit dan tidak menerima nilai nonpositif', function (): void {
    $this->bills->configureFee($this->wave, 3000000, $this->admin);
    expect($this->wave->fresh()->entrance_fee)->toBe(3000000)
        ->and(AuditLog::query()->where('action', 'ppdb.entrance_fee_configured')->count())->toBe(2);
    foreach ([0, -1] as $invalid) {
        expect(fn () => $this->bills->configureFee($this->wave, $invalid, $this->admin))->toThrow(ValidationException::class);
    }
    expect(fn () => $this->bills->issueForWave($this->wave, $this->admin))->toThrow(ValidationException::class);
    expect(PpdbEntranceBill::count())->toBe(0);
});

test('tagihan yang kelulusannya dikembalikan tidak diterbitkan ulang atau diperpanjang', function (): void {
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    $original = PpdbEntranceBill::query()->sole();
    app(PpdbService::class)->score($this->applicant, 60, 60, 'failed', 'Koreksi', $this->admin);
    $this->travelTo(CarbonImmutable::now()->addDays(10));
    app(PpdbService::class)->score($this->applicant, 90, 90, 'passed', 'Verifikasi ulang', $this->admin);
    expect(PpdbEntranceBill::query()->sole()->id)->toBe($original->id)
        ->and(PpdbEntranceBill::query()->sole()->due_at->equalTo($original->due_at))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'ppdb.entrance_bill_issued')->count())->toBe(1);
});

test('wali terhubung dapat membaca tagihan anaknya dan wali lain ditolak', function (): void {
    $guardian = User::factory()->create();
    $guardian->assignRole(Role::Guardian->value);
    Guardian::factory()->create(['user_id' => $guardian->id, 'phone' => '081234567899']);
    $this->applicant->forceFill(['parent_phone' => '081234567899', 'guardian_type' => 'father'])->save();
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    expect($this->bills->forApplicant($this->applicant, $guardian)->amount)->toBe(2500000);
    $other = User::factory()->create();
    $other->assignRole(Role::Guardian->value);
    Guardian::factory()->create(['user_id' => $other->id, 'phone' => '081234567800']);
    expect(fn () => $this->bills->forApplicant($this->applicant, $other))->toThrow(ModelNotFoundException::class);
});

test('pendaftar dengan tagihan tidak dapat dipindahkan ke gelombang lain', function (): void {
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    $other = $this->wave->replicate();
    $other->name = 'Gelombang lain';
    $other->save();
    expect(fn () => app(PpdbService::class)->saveApplicant($this->applicant, ['ppdb_wave_id' => $other->id], null, $this->admin))->toThrow(ValidationException::class);
    expect($this->applicant->fresh()->ppdb_wave_id)->toBe($this->wave->id);
});

test('tagihan membekukan jenis nominal dan periode SPP bulan pertama bersama uang pangkal', function (): void {
    $fee = FeeType::factory()->create([
        'unit_id' => $this->wave->unit_id,
        'category' => FeeType::CATEGORY_SPP,
        'name' => 'SPP MI',
        'default_amount' => 350000,
    ]);
    $this->bills->configureFee($this->wave, 2500000, $this->admin, sppFeeTypeId: $fee->id);
    $this->portal->announceWave($this->wave, false, null, $this->admin);
    $fee->update(['default_amount' => 420000]);
    $this->portal->announceWave($this->wave, false, null, $this->admin);

    $bill = PpdbEntranceBill::query()->sole();
    expect($bill->amount)->toBe(2850000)
        ->and($bill->entrance_amount)->toBe(2500000)
        ->and($bill->spp_fee_type_id)->toBe($fee->id)
        ->and($bill->spp_amount)->toBe(350000)
        ->and($bill->spp_period->toDateString())->toBe('2030-07-01');
});

test('rincian komponen per kelamin dan nominal SPP ketikan panitia dibekukan ke tagihan', function (): void {
    $fee = FeeType::factory()->create([
        'unit_id' => $this->wave->unit_id, 'category' => FeeType::CATEGORY_SPP,
        'name' => 'SPP MI', 'default_amount' => 350000,
    ]);
    $female = PpdbApplicant::query()->forceCreate([
        'unit_id' => $this->wave->unit_id, 'ppdb_wave_id' => $this->wave->id,
        'registration_number' => 'PANGKAL-P', 'name' => 'Pendaftar Putri', 'gender' => 'P',
        'status' => PpdbApplicant::PAID, 'decision' => 'passed',
    ]);

    $this->actingAs($this->admin)->put(route('admin.ppdb.waves.entrance-fee.update', $this->wave), [
        'components' => [
            'L' => [['name' => ' Uang Pembangunan ', 'amount' => '2500000'], ['name' => 'Uang Seragam', 'amount' => 750000], ['name' => 'Uang Bangku', 'amount' => 250000]],
            'P' => [['name' => 'Uang Pembangunan', 'amount' => 2500000], ['name' => 'Seragam Putri', 'amount' => 900000]],
        ],
        'spp_fee_type_id' => $fee->id,
        'spp_amount' => 300000,
    ])->assertSessionHasNoErrors();

    $wave = $this->wave->fresh();
    expect($wave->entrance_fee_male)->toBe(3500000)->and($wave->entrance_fee_female)->toBe(3400000)
        ->and($wave->entrance_components['L'][0])->toBe(['name' => 'Uang Pembangunan', 'amount' => 2500000])
        ->and($wave->spp_amount)->toBe(300000);
    expect(AuditLog::query()->where('action', 'ppdb.entrance_fee_configured')->latest('id')->firstOrFail()->after)
        ->toHaveKey('entrance_components');

    $this->portal->announceWave($this->wave, false, null, $this->admin);
    // Perubahan rincian sesudah terbit tidak menyentuh tagihan (pengaturan juga terkunci).
    $this->actingAs($this->admin)->put(route('admin.ppdb.waves.entrance-fee.update', $this->wave), [
        'components' => ['L' => [['name' => 'Lain', 'amount' => 1]], 'P' => [['name' => 'Lain', 'amount' => 1]]],
    ])->assertSessionHasErrors('components');

    $male = $this->applicant->entranceBill()->firstOrFail();
    expect($male->amount)->toBe(3800000)->and($male->entrance_amount)->toBe(3500000)->and($male->spp_amount)->toBe(300000)
        ->and($male->lines())->toBe([
            ['label' => 'Uang Pembangunan', 'amount' => 2500000],
            ['label' => 'Uang Seragam', 'amount' => 750000],
            ['label' => 'Uang Bangku', 'amount' => 250000],
            ['label' => 'SPP Juli 2030', 'amount' => 300000],
        ]);
    $bill = $female->entranceBill()->firstOrFail();
    expect($bill->amount)->toBe(3700000)->and($bill->lines()[1])->toBe(['label' => 'Seragam Putri', 'amount' => 900000]);
});

test('rincian komponen menolak daftar kosong nama kosong dan nominal nonpositif', function (array $components, string $error): void {
    $this->actingAs($this->admin)->put(route('admin.ppdb.waves.entrance-fee.update', $this->wave), ['components' => $components])
        ->assertSessionHasErrors($error);
    expect($this->wave->fresh()->entrance_components)->toBeNull();
})->with([
    'putri kosong' => [['L' => [['name' => 'Pangkal', 'amount' => 1000]], 'P' => []], 'components.P'],
    'nama kosong' => [['L' => [['name' => '', 'amount' => 1000]], 'P' => [['name' => 'Pangkal', 'amount' => 1000]]], 'components.L.0.name'],
    'nominal nol' => [['L' => [['name' => 'Pangkal', 'amount' => 0]], 'P' => [['name' => 'Pangkal', 'amount' => 1000]]], 'components.L.0.amount'],
]);
