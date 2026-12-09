<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\AllowanceType;
use App\Models\Classroom;
use App\Models\PayrollSlip;
use App\Models\StaffAllowance;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\AllowanceService;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->treasurer);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->month = now('Asia/Makassar')->format('Y-m');
    $staff = fn (string $name) => StaffProfile::query()->create([
        'user_id' => User::factory()->create(['name' => $name, 'is_active' => true])->id, 'unit_id' => $this->unit->id,
        'position' => 'Guru', 'base_salary' => 1_000_000, 'allowance' => 200_000, 'hourly_rate' => 0,
    ]);
    $this->ani = $staff('Ani');
    $this->budi = $staff('Budi');
    $this->year = AcademicYear::factory()->active()->create();
    $this->generate = fn () => $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => $this->month])->assertSessionHasNoErrors();
});

function makeType(array $over = []): AllowanceType
{
    return AllowanceType::query()->create([...['name' => 'Bendahara', 'default_amount' => 150_000, 'source' => 'manual', 'unit_id' => null, 'is_active' => true], ...$over]);
}

test('bendahara membuat jenis dan menugaskan ke beberapa pegawai, rincian masuk draf dan slip PDF', function (): void {
    $this->actingAs($this->treasurer)->post(route('admin.allowances.types.store'), [
        'name' => 'Bendahara', 'default_amount' => 150_000, 'source' => 'manual', 'unit_id' => null, 'is_active' => true,
    ])->assertSessionHasNoErrors();
    $type = AllowanceType::query()->sole();

    $this->actingAs($this->treasurer)->post(route('admin.allowances.assign'), [
        'allowance_type_id' => $type->id, 'staff_ids' => [$this->ani->id, $this->budi->id], 'amount' => null, 'starts_on' => now()->startOfMonth()->toDateString(),
    ])->assertSessionHasNoErrors();
    expect(StaffAllowance::query()->count())->toBe(2);

    ($this->generate)();
    $slip = PayrollSlip::query()->where('staff_profile_id', $this->ani->id)->sole();
    expect($slip->allowance)->toBe(350_000)
        ->and($slip->allowanceLines()->sole()->only(['name', 'amount']))->toBe(['name' => 'Bendahara', 'amount' => 150_000]);

    $this->actingAs($this->treasurer)->get(route('admin.payroll.slip', $slip))->assertOk();
    $this->actingAs($this->treasurer)->get(route('admin.allowances.index'))->assertOk();
});

test('wali kelas mendapat tunjangan otomatis satu kali walau memegang dua rombel', function (): void {
    makeType(['name' => 'Wali Kelas', 'default_amount' => 100_000, 'source' => 'homeroom']);
    Classroom::factory()->count(2)->create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'homeroom_teacher_id' => $this->ani->user_id, 'is_active' => true]);

    ($this->generate)();
    $ani = PayrollSlip::query()->where('staff_profile_id', $this->ani->id)->sole();
    expect($ani->allowance)->toBe(300_000)->and($ani->allowanceLines()->count())->toBe(1);
    expect(PayrollSlip::query()->where('staff_profile_id', $this->budi->id)->sole()->allowance)->toBe(200_000);
});

test('penugasan diakhiri tetap tersimpan sebagai riwayat dan tidak berlaku bulan berikutnya', function (): void {
    $type = makeType();
    $this->actingAs($this->treasurer)->post(route('admin.allowances.assign'), [
        'allowance_type_id' => $type->id, 'staff_ids' => [$this->ani->id], 'starts_on' => now()->subMonths(2)->startOfMonth()->toDateString(),
    ])->assertSessionHasNoErrors();
    $row = StaffAllowance::query()->sole();

    // Penugasan tumpang tindih dilewati.
    $this->actingAs($this->treasurer)->post(route('admin.allowances.assign'), [
        'allowance_type_id' => $type->id, 'staff_ids' => [$this->ani->id], 'starts_on' => now()->startOfMonth()->toDateString(),
    ])->assertSessionHasNoErrors();
    expect(StaffAllowance::query()->count())->toBe(1);

    $this->actingAs($this->treasurer)->post(route('admin.allowances.end', $row), ['ends_on' => now()->subMonth()->endOfMonth()->toDateString()])->assertSessionHasNoErrors();
    expect(StaffAllowance::query()->count())->toBe(1);

    ($this->generate)();
    expect(PayrollSlip::query()->where('staff_profile_id', $this->ani->id)->sole()->allowance)->toBe(200_000);
    $this->actingAs($this->treasurer)->get(route('admin.allowances.index', ['riwayat' => 1]))->assertOk();
});

test('ambil ulang tunjangan memperbarui draf, slip lama tidak berubah saat master diubah, dan total tidak boleh di bawah rincian', function (): void {
    $type = makeType();
    ($this->generate)();
    $slip = PayrollSlip::query()->where('staff_profile_id', $this->ani->id)->sole();
    expect($slip->allowance)->toBe(200_000);

    $this->actingAs($this->treasurer)->post(route('admin.allowances.assign'), [
        'allowance_type_id' => $type->id, 'staff_ids' => [$this->ani->id], 'starts_on' => now()->startOfMonth()->toDateString(),
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->treasurer)->post(route('admin.payroll.refresh-allowances'), ['unit_id' => $this->unit->id, 'month' => $this->month])->assertSessionHasNoErrors();
    expect($slip->fresh()->allowance)->toBe(350_000);

    // ADR-077: draf mengikuti master secara otomatis (slip dibayar dibekukan, lihat PayrollAutomationTest).
    $this->actingAs($this->treasurer)->put(route('admin.allowances.types.update', $type), [
        'name' => 'Bendahara', 'default_amount' => 999_000, 'source' => 'manual', 'unit_id' => null, 'is_active' => true,
    ])->assertSessionHasNoErrors();
    expect($slip->allowanceLines()->sole()->amount)->toBe(999_000);

    $payload = ['base_salary' => 1_000_000, 'allowance' => 100_000, 'teaching_hours' => 0, 'hourly_rate' => 0, 'bonus' => 0, 'attendance_deduction' => 0, 'loan_deduction' => 0, 'other_deduction' => 0];
    $this->actingAs($this->treasurer)->put(route('admin.payroll.update', $slip), $payload)->assertSessionHasErrors('allowance');
    $this->actingAs($this->treasurer)->put(route('admin.payroll.update', $slip), [...$payload, 'allowance' => 1_200_000])->assertSessionHasNoErrors();
    expect($slip->fresh()->allowance)->toBe(1_200_000)->and($slip->allowanceLines()->count())->toBe(1);
});

test('guru tanpa izin penggajian tidak bisa membuka atau mengubah master tunjangan', function (): void {
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($teacher)->get(route('admin.allowances.index'))->assertForbidden();
    $this->actingAs($teacher)->post(route('admin.allowances.types.store'), ['name' => 'X', 'default_amount' => 1, 'source' => 'manual', 'is_active' => true])->assertForbidden();
});

test('nama jenis ganda dan penugasan wali kelas manual ditolak', function (): void {
    $type = makeType(['name' => 'Wali Kelas', 'source' => 'homeroom']);
    $this->actingAs($this->treasurer)->post(route('admin.allowances.types.store'), ['name' => 'Wali Kelas', 'default_amount' => 1, 'source' => 'manual', 'unit_id' => null, 'is_active' => true])
        ->assertSessionHasErrors('name');
    $this->actingAs($this->treasurer)->post(route('admin.allowances.assign'), ['allowance_type_id' => $type->id, 'staff_ids' => [$this->ani->id], 'starts_on' => now()->toDateString()])
        ->assertSessionHasErrors('allowance_type_id');
});

test('penugasan bisa diubah, tidak boleh tumpang tindih, dan dihapus bila belum masuk slip dibayar', function (): void {
    $type = makeType();
    $start = now()->startOfMonth()->toDateString();
    $this->actingAs($this->treasurer)->post(route('admin.allowances.assign'), ['allowance_type_id' => $type->id, 'staff_ids' => [$this->ani->id], 'starts_on' => $start])->assertSessionHasNoErrors();
    $row = StaffAllowance::query()->sole();

    $this->actingAs($this->treasurer)->put(route('admin.allowances.update', $row), ['amount' => 175_000, 'starts_on' => $start, 'ends_on' => now()->endOfMonth()->toDateString()])->assertSessionHasNoErrors();
    expect($row->fresh()->amount)->toBe(175_000)->and($row->fresh()->ends_on)->not->toBeNull();
    $this->actingAs($this->treasurer)->put(route('admin.allowances.update', $row), ['amount' => null, 'starts_on' => $start, 'ends_on' => now()->startOfMonth()->subDay()->toDateString()])->assertSessionHasErrors('ends_on');

    // Penugasan kedua (setelah akhir bulan) lalu diubah agar menimpa yang pertama ditolak.
    $second = StaffAllowance::query()->create(['allowance_type_id' => $type->id, 'staff_profile_id' => $this->ani->id, 'starts_on' => now()->addMonths(2)->toDateString()]);
    $this->actingAs($this->treasurer)->put(route('admin.allowances.update', $second), ['amount' => null, 'starts_on' => $start])->assertSessionHasErrors('starts_on');

    // Draf tidak menghalangi hapus; slip dibayar/dibatalkan menghalangi.
    ($this->generate)();
    $slip = PayrollSlip::query()->where('staff_profile_id', $this->ani->id)->sole();
    expect($slip->allowanceLines()->count())->toBe(1);
    $this->actingAs($this->treasurer)->delete(route('admin.allowances.destroy', $second))->assertSessionHasNoErrors();
    expect(StaffAllowance::query()->count())->toBe(1);

    $slip->update(['status' => PayrollSlip::CANCELLED]);
    $this->actingAs($this->treasurer)->delete(route('admin.allowances.destroy', $row))->assertSessionHasErrors('assignment');
    expect(StaffAllowance::query()->count())->toBe(1);
});

test('jenis tunjangan hanya bisa dihapus bila belum pernah dipakai', function (): void {
    $unused = makeType(['name' => 'Cadangan']);
    $used = makeType(['name' => 'Dipakai']);
    StaffAllowance::query()->create(['allowance_type_id' => $used->id, 'staff_profile_id' => $this->ani->id, 'starts_on' => now()->toDateString()]);

    $this->actingAs($this->treasurer)->delete(route('admin.allowances.types.destroy', $used))->assertSessionHasErrors('type');
    $this->actingAs($this->treasurer)->delete(route('admin.allowances.types.destroy', $unused))->assertSessionHasNoErrors();
    expect(AllowanceType::query()->pluck('name')->all())->toBe(['Dipakai']);
    $this->actingAs($this->treasurer)->get(route('admin.allowances.index'))->assertOk();
});

test('ceklis jabatan di form pegawai: centang menugaskan, cabut mengakhiri, boleh lebih dari satu', function (): void {
    $kepsek = makeType(['name' => 'Kepala Sekolah', 'default_amount' => 500_000]);
    $bendahara = makeType();
    $service = app(AllowanceService::class);

    $service->syncChecklist($this->ani, [$kepsek->id, $bendahara->id], $this->treasurer);
    expect($service->checkedTypeIds($this->ani))->toEqualCanonicalizing([$kepsek->id, $bendahara->id]);

    // Mengubah nominal master ikut mengubah tunjangan (penugasan tanpa nominal khusus).
    $kepsek->update(['default_amount' => 600_000]);
    expect($service->forMonth($this->ani, now('Asia/Makassar')->toImmutable()))->toContain(
        ['allowance_type_id' => $kepsek->id, 'name' => 'Kepala Sekolah', 'amount' => 600_000],
    );

    $service->syncChecklist($this->ani, [$bendahara->id], $this->treasurer);
    expect($service->checkedTypeIds($this->ani))->toBe([$bendahara->id]);

    // Dicentang ulang tidak menggandakan penugasan.
    $service->syncChecklist($this->ani, [$bendahara->id], $this->treasurer);
    expect(StaffAllowance::query()->where('staff_profile_id', $this->ani->id)->where('allowance_type_id', $bendahara->id)->count())->toBe(1);
});

test('ceklis menolak pegawai tanpa unit dan jenis milik unit lain', function (): void {
    $service = app(AllowanceService::class);
    $other = Unit::factory()->create(['code' => 'MTS']);
    $foreign = makeType(['name' => 'Kepala MTs', 'unit_id' => $other->id]);
    expect(fn () => $service->syncChecklist($this->ani, [$foreign->id], $this->treasurer))->toThrow(ValidationException::class);

    $noUnit = StaffProfile::query()->create([
        'user_id' => User::factory()->create()->id, 'unit_id' => null, 'position' => 'Ketua Yayasan', 'base_salary' => 0, 'allowance' => 0, 'hourly_rate' => 0,
    ]);
    expect(fn () => $service->syncChecklist($noUnit, [makeType(['name' => 'Ketua Yayasan'])->id], $this->treasurer))->toThrow(ValidationException::class);
    $service->syncChecklist($noUnit, [], $this->treasurer);
});
