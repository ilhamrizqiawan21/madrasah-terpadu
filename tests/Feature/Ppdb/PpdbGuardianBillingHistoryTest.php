<?php

declare(strict_types=1);

use App\Models\AcademicYear;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    config()->set('services.midtrans.server_key', 'SB-Mid-server-test-key');
    config()->set('services.midtrans.client_key', 'SB-Mid-client-test-key');
    config()->set('services.midtrans.is_production', false);
    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create(['name' => '2027/2028', 'starts_on' => '2027-07-13', 'ends_on' => '2027-12-19']);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'Gelombang 1', 'quota' => 10,
        'form_fee' => 150000, 'opens_on' => '2026-12-01', 'closes_on' => '2027-01-31', 'is_active' => true,
    ]);
    $register = fn (string $name, string $phone) => app(PpdbService::class)->registerOnline([
        'ppdb_wave_id' => $this->wave->id, 'name' => $name, 'gender' => 'L', 'birth_place' => 'Kolaka', 'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1', 'father_name' => 'Ayah '.$name, 'mother_name' => 'Ibu '.$name, 'parent_phone' => $phone, 'guardian_type' => 'father',
    ], null, [])['applicant'];
    $this->child = $register('Anak Wali', '081211110001');
    $register('Anak Lain', '081211110002');
    $this->guardian = User::query()->where('username', '081211110001')->sole();
});

afterEach(fn () => Carbon::setTestNow());

test('wali yang anaknya masih pendaftar melihat anak itu di konteks portal, bukan anak wali lain', function (): void {
    $this->actingAs($this->guardian)->get(route('guardian.billing'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('guardianContext.ppdbChildren', 1)
            ->where('guardianContext.ppdbChildren.0.name', 'Anak Wali')
            ->has('guardianContext.children', 0));
});

test('menu Tagihan menampilkan biaya formulir calon siswa yang bisa dibayar online', function (): void {
    $this->actingAs($this->guardian)->get(route('guardian.billing'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/billing')
            ->has('ppdb', 1)
            ->where('ppdb.0.id', $this->child->id)
            ->where('ppdb.0.bills.0.key', 'form')
            ->where('ppdb.0.bills.0.amount', 150000)
            ->where('ppdb.0.bills.0.paid', false)
            ->where('ppdb.0.bills.0.can_pay', true));
});

test('menu Riwayat menampilkan tahapan pendaftaran calon siswa', function (): void {
    $this->actingAs($this->guardian)->get(route('guardian.history'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/history')
            ->where('history', null)
            ->has('ppdb', 1)
            ->where('ppdb.0.name', 'Anak Wali')
            ->where('ppdb.0.timeline.0.state', 'done'));
});

test('pendaftar kedaluwarsa tetap tampil tetapi tidak bisa dibayar', function (): void {
    Carbon::setTestNow('2027-07-13 09:00:00');
    $this->actingAs($this->guardian)->get(route('guardian.billing'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ppdb.0.expired', true)
            ->where('ppdb.0.bills.0.can_pay', false));
});

test('biaya formulir yang sudah dibayar tetap memakai nominal transaksi ketika tarif gelombang berubah', function (int $newFee): void {
    $this->child->forceFill([
        'status' => PpdbApplicant::PAID, 'fee_amount' => 150000, 'fee_paid_at' => now(),
    ])->save();
    $this->wave->forceFill(['form_fee' => $newFee])->save();

    $this->actingAs($this->guardian)->get(route('guardian.billing'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ppdb.0.bills.0.key', 'form')
            ->where('ppdb.0.bills.0.amount', 150000)
            ->where('ppdb.0.bills.0.paid', true)
            ->where('ppdb.0.bills.0.can_pay', false));
})->with([200000, 0]);
