<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\BosActivity;
use App\Models\BosExpense;
use App\Models\BosTranche;
use App\Models\CashAccount;
use App\Models\CashEntry;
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

function bosTranche(object $t, int $amount, string $name = 'Tahap 1')
{
    $boxId = app(\App\Services\Accounting\CashBoxService::class)->defaultFor($t->unit->id, 'bank')->id;

    return $t->actingAs($t->treasurer)->post(route('admin.bos-tranches.store'), [
        'unit_id' => $t->unit->id, 'fiscal_year' => $t->year, 'fund_type' => 'reguler', 'name' => $name,
        'received_date' => $t->today, 'amount' => $amount, 'cash_box_id' => $boxId,
    ]);
}

function bosActivity(object $t, BosTranche $tranche, int $budget, string $name = 'Pembelian ATK')
{
    return $t->actingAs($t->treasurer)->post(route('admin.bos-rkas.store'), [
        'bos_tranche_id' => $tranche->id, 'name' => $name, 'budget' => $budget,
    ]);
}

function bosSpend(object $t, BosActivity $activity, int $amount)
{
    $boxId = app(\App\Services\Accounting\CashBoxService::class)->defaultFor($t->unit->id, 'bank')->id;

    return $t->actingAs($t->treasurer)->post(route('admin.bos-bku.store'), [
        'bos_activity_id' => $activity->id, 'spent_date' => $t->today, 'amount' => $amount,
        'cash_box_id' => $boxId, 'vendor' => 'Toko Sinar', 'description' => 'Kertas dan tinta',
    ]);
}

test('termin masuk ke BKU, pagu RKAS dibatasi dana termin, belanja dibatasi pagu', function (): void {
    bosTranche($this, 10_000_000)->assertSessionHasNoErrors();
    $tranche = BosTranche::query()->sole();
    expect(CashEntry::query()->sole())->direction->toBe('in')->amount->toBe(10_000_000)->source_type->toBe('bos_tranche');

    bosActivity($this, $tranche, 6_000_000)->assertSessionHasNoErrors();
    bosActivity($this, $tranche, 5_000_000, 'Honor')->assertSessionHasErrors('budget');
    bosActivity($this, $tranche, 4_000_000, 'Honor')->assertSessionHasNoErrors();
    bosActivity($this, $tranche, 1_000, 'Pembelian ATK')->assertSessionHasErrors('budget');

    $atk = BosActivity::query()->where('name', 'Pembelian ATK')->sole();
    bosSpend($this, $atk, 6_500_000)->assertSessionHasErrors('amount');
    bosSpend($this, $atk, 2_500_000)->assertSessionHasNoErrors();

    // Pagu tidak boleh diturunkan di bawah realisasi.
    $this->actingAs($this->treasurer)->put(route('admin.bos-rkas.update', $atk), ['name' => 'Pembelian ATK', 'budget' => 2_000_000])
        ->assertSessionHasErrors('budget');
    // Kegiatan yang sudah punya belanja tidak bisa dihapus, termin yang punya kegiatan tidak bisa dibatalkan.
    $this->actingAs($this->treasurer)->delete(route('admin.bos-rkas.destroy', $atk))->assertSessionHasErrors('activity');
    $this->actingAs($this->treasurer)->post(route('admin.bos-tranches.cancel', $tranche), ['reason' => 'Salah input'])->assertSessionHasErrors('reason');

    $this->actingAs($this->treasurer)->get(route('admin.bos-bku.index', ['unit' => $this->unit->id, 'year' => $this->year]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/bos-bku')
            ->where('summary.in', 10_000_000)->where('summary.out', 2_500_000)->where('summary.closing', 7_500_000)
            ->where('balance', 7_500_000)
            ->where('rows.0.running', 7_500_000)
            ->where('activities', fn ($list) => collect($list)->firstWhere('id', $atk->id)['left'] === 3_500_000));

    $this->actingAs($this->treasurer)->get(route('admin.bos-rkas.index', ['unit' => $this->unit->id, 'year' => $this->year]))
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/bos-rkas')->has('rows', 2)->where('tranches.0.budgeted', 10_000_000));
});

test('membatalkan belanja membuat entri pembalik dan mengembalikan pagu; BKU umum tidak bisa memakai dana BOS', function (): void {
    bosTranche($this, 5_000_000);
    $tranche = BosTranche::query()->sole();
    bosActivity($this, $tranche, 3_000_000);
    $activity = BosActivity::query()->sole();
    bosSpend($this, $activity, 3_000_000)->assertSessionHasNoErrors();
    $expense = BosExpense::query()->sole();

    // Entri BOS tidak bisa dikoreksi dari Buku Kas Umum.
    $this->actingAs($this->treasurer)->post(route('admin.cash-book.reverse', $expense->cash_entry_id), ['reason' => 'Batal'])
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->treasurer)->post(route('admin.bos-bku.cancel', $expense), ['reason' => 'Barang dikembalikan'])->assertSessionHasNoErrors();
    $this->actingAs($this->treasurer)->post(route('admin.bos-bku.cancel', $expense), ['reason' => 'Barang dikembalikan'])->assertSessionHasErrors('reason');
    expect($expense->fresh()->cancelled_at)->not->toBeNull()
        ->and(CashEntry::query()->where('reverses_entry_id', $expense->cash_entry_id)->exists())->toBeTrue();
    bosSpend($this, $activity, 3_000_000)->assertSessionHasNoErrors();

    // Pengeluaran umum dengan sumber dana BOS ditolak.
    $bos = CashAccount::query()->where('system_key', CashAccount::SYSTEM_BOS_INCOME)->sole();
    $power = CashAccount::query()->create(['unit_id' => $this->unit->id, 'name' => 'Listrik', 'direction' => 'out', 'is_active' => true]);
    $this->actingAs($this->treasurer)->post(route('admin.cash-book.expense'), [
        'unit_id' => $this->unit->id, 'cash_account_id' => $power->id, 'funding_account_id' => $bos->id,
        'cash_box_id' => app(\App\Services\Accounting\CashBoxService::class)->defaultFor($this->unit->id, 'bank')->id, 'amount' => 1_000, 'entry_date' => $this->today, 'description' => 'Bayar listrik',
    ])->assertSessionHasErrors('funding_account_id');
});

test('termin tanpa kegiatan bisa dibatalkan; peran tanpa izin ditolak', function (): void {
    bosTranche($this, 2_000_000);
    $tranche = BosTranche::query()->sole();
    $this->actingAs($this->treasurer)->post(route('admin.bos-tranches.cancel', $tranche), ['reason' => 'Nominal salah'])->assertSessionHasNoErrors();
    expect($tranche->fresh()->cancelled_at)->not->toBeNull();
    bosActivity($this, $tranche, 1_000)->assertSessionHasErrors('bos_tranche_id');

    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);
    $this->actingAs($teacher)->get(route('admin.bos-tranches.index'))->assertForbidden();
});
