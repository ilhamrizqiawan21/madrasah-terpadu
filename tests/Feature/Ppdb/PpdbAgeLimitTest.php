<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->year = AcademicYear::factory()->active()->create(['name' => '2027/2028', 'starts_on' => '2027-07-01']);
});

afterEach(fn () => Carbon::setTestNow());

function ageWave(array $extra = []): PpdbWave
{
    return PpdbWave::query()->create([
        'unit_id' => test()->unit->id, 'academic_year_id' => test()->year->id, 'name' => 'Gelombang 1', 'quota' => 10,
        'form_fee' => 0, 'opens_on' => '2026-12-01', 'closes_on' => '2027-01-31', 'is_active' => true, ...$extra,
    ]);
}

function agePayload(int $waveId, string $birthDate, array $extra = []): array
{
    return [
        'ppdb_wave_id' => $waveId, 'name' => 'Calon Usia', 'gender' => 'L', 'birth_place' => 'Kolaka', 'birth_date' => $birthDate,
        'address' => 'Jl. Pemuda 1', 'father_name' => 'Ayah', 'mother_name' => 'Ibu', 'parent_phone' => '081234567890',
        'guardian_type' => 'father', 'consent' => '1', ...$extra,
    ];
}

test('panitia mengatur batas usia gelombang secara bebas; kosong berarti tanpa batas', function (): void {
    $base = ['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'quota' => 10, 'form_fee' => 0, 'is_active' => '1'];
    $this->actingAs($this->admin)->post(route('admin.ppdb.waves.store'), [...$base, 'name' => 'Gelombang 1 - Inden / Dini'])->assertSessionHasNoErrors();
    expect(PpdbWave::query()->sole()->min_age_months)->toBeNull();

    $wave = PpdbWave::query()->sole();
    $this->actingAs($this->admin)->put(route('admin.ppdb.waves.update', $wave), [...$base, 'name' => $wave->name,
        'min_age_years' => 5, 'min_age_extra_months' => 6, 'max_age_years' => 7])->assertSessionHasNoErrors();
    expect($wave->fresh()->min_age_months)->toBe(66)->and($wave->fresh()->max_age_months)->toBe(95);

    $this->actingAs($this->admin)->put(route('admin.ppdb.waves.update', $wave), [...$base, 'name' => $wave->name,
        'min_age_years' => 8, 'max_age_years' => 6])->assertSessionHasErrors('max_age_years');
});

test('pendaftaran situs ditolak bila usia per tanggal mulai tahun ajaran di bawah minimal atau di atas maksimal', function (): void {
    $wave = ageWave(['min_age_months' => 72, 'max_age_months' => 95]);

    // 1 Juli 2027: lahir 2 Juli 2021 = 5 tahun 11 bulan (kurang), 1 Juli 2021 = tepat 6 tahun (boleh).
    $this->post('/ppdb/daftar', agePayload($wave->id, '2021-07-02'))->assertSessionHasErrors('birth_date');
    $this->post('/ppdb/daftar', agePayload($wave->id, '2019-06-30', ['name' => 'Terlalu Tua']))->assertSessionHasErrors('birth_date');
    expect(PpdbApplicant::count())->toBe(0);

    $this->post('/ppdb/daftar', agePayload($wave->id, '2021-07-01'))->assertSessionHasNoErrors();
    $this->post('/ppdb/daftar', agePayload($wave->id, '2019-07-02', ['name' => 'Tujuh Tahun', 'parent_phone' => '081234567891']))->assertSessionHasNoErrors();
    expect(PpdbApplicant::count())->toBe(2);
});

test('input panitia ikut dicek; data lama yang tanggal lahirnya tidak diubah tetap bisa disunting', function (): void {
    $wave = ageWave();
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.store'), agePayload($wave->id, '2025-01-01'))->assertSessionHasNoErrors();
    $applicant = PpdbApplicant::query()->sole();

    $wave->forceFill(['min_age_months' => 72])->save();
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.store'), agePayload($wave->id, '2024-01-01', ['name' => 'Bayi', 'parent_phone' => '081234567892']))
        ->assertSessionHasErrors('birth_date');

    $this->actingAs($this->admin)->put(route('admin.ppdb.applicants.update', $applicant), agePayload($wave->id, '2025-01-01', ['name' => 'Nama Baru']))
        ->assertSessionHasNoErrors();
    expect($applicant->fresh()->name)->toBe('Nama Baru');
    $this->actingAs($this->admin)->put(route('admin.ppdb.applicants.update', $applicant), agePayload($wave->id, '2025-02-01'))
        ->assertSessionHasErrors('birth_date');
});

test('formulir pendaftaran situs menampilkan batas usia gelombang', function (): void {
    ageWave(['min_age_months' => 72, 'max_age_months' => 95]);

    $this->get(route('site.ppdb.create'))->assertOk()->assertSee('usia minimal 6 tahun dan maksimal 7 tahun per 1 Juli 2027');
});

test('situs tidak menawarkan gelombang yang sudah diumumkan atau tahun ajarannya sudah mulai', function (): void {
    ageWave(['name' => 'Gelombang Terbuka']);
    ageWave(['name' => 'Gelombang Selesai'])->forceFill(['flow' => 'staged', 'announced_at' => now()])->save();
    $started = AcademicYear::factory()->create(['name' => '2026/2027', 'starts_on' => '2026-07-01']);
    ageWave(['name' => 'Gelombang Lampau', 'academic_year_id' => $started->id]);

    $this->get(route('site.ppdb.create'))->assertOk()
        ->assertSee('Gelombang Terbuka')->assertDontSee('Gelombang Selesai')->assertDontSee('Gelombang Lampau');

    $done = PpdbWave::query()->where('name', 'Gelombang Selesai')->sole();
    $this->post(route('site.ppdb.store'), agePayload($done->id, '2020-01-01'))->assertSessionHasErrors('ppdb_wave_id');
});
