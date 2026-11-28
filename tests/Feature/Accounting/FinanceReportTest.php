<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\BosActivity;
use App\Models\BosTranche;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::CashBook->value => true], $this->treasurer);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->today = now('Asia/Makassar')->toDateString();
    $this->year = now('Asia/Makassar')->year;
});

test('laporan kas BOS merangkum termin, pagu, realisasi, dan saldo per unit', function (): void {
    $this->actingAs($this->treasurer)->post(route('admin.bos-tranches.store'), [
        'unit_id' => $this->unit->id, 'fiscal_year' => $this->year, 'name' => 'Tahap 1', 'received_date' => $this->today, 'amount' => 1_000_000, 'cash_box' => 'bank',
    ]);
    $this->actingAs($this->treasurer)->post(route('admin.bos-rkas.store'), ['bos_tranche_id' => BosTranche::query()->sole()->id, 'name' => 'ATK', 'budget' => 600_000]);
    $this->actingAs($this->treasurer)->post(route('admin.bos-bku.store'), [
        'bos_activity_id' => BosActivity::query()->sole()->id, 'spent_date' => $this->today, 'amount' => 250_000, 'cash_box' => 'bank', 'description' => 'Kertas',
    ]);

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.bos', ['year' => $this->year]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/finance-bos')
            ->where('rows.0.in', 1_000_000)->where('rows.0.out', 250_000)->where('rows.0.closing', 750_000)
            ->where('rows.0.budget', 600_000)->where('rows.0.tranches.0.spent', 250_000));

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.bos', ['year' => $this->year, 'export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.bos', ['year' => $this->year, 'export' => 'excel']))->assertOk();
});

test('laporan kas ZIS menghitung saldo per kategori dan penyaluran per golongan', function (): void {
    $post = fn (string $kind, string $cat, int $amount, string $type) => $this->actingAs($this->treasurer)->post(route('admin.zis.store'), [
        'unit_id' => $this->unit->id, 'kind' => $kind, 'category' => $cat, 'transaction_date' => $this->today,
        'amount' => $amount, 'cash_box' => 'cash', 'party_type' => $type, 'party_name' => 'Fulan',
    ]);
    $post('receipt', 'zakat_fitrah', 500_000, 'guardian');
    $post('distribution', 'zakat_fitrah', 200_000, 'fakir');

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.zis'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/finance-zis')
            ->where('categories.3.key', 'zakat_fitrah')->where('categories.3.closing', 300_000)
            ->where('recipients.0.label', 'Fakir')->where('recipients.0.amount', 200_000));
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.zis', ['export' => 'excel']))->assertOk();
});

test('rekap penggajian per bulan dan per pegawai', function (): void {
    StaffProfile::query()->create([
        'user_id' => User::factory()->create(['name' => 'Ani', 'is_active' => true])->id, 'unit_id' => $this->unit->id,
        'base_salary' => 1_000_000, 'allowance' => 100_000, 'hourly_rate' => 0,
    ]);
    $this->actingAs($this->treasurer)->post(route('admin.payroll.generate'), ['unit_id' => $this->unit->id, 'month' => now('Asia/Makassar')->format('Y-m')]);
    $month = now('Asia/Makassar')->month - 1;

    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.payroll', ['year' => $this->year]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/finance-payroll')
            ->where("months.{$month}.count", 1)->where("months.{$month}.net", 1_100_000)->where("months.{$month}.paid", 0)
            ->where('staff.0.name', 'Ani'));
    $this->actingAs($this->treasurer)->get(route('admin.reports.finance.payroll', ['export' => 'pdf']))->assertOk();

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($teacher)->get(route('admin.reports.finance.payroll'))->assertForbidden();
});
