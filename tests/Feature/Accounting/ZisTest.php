<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role as RoleEnum;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\Unit;
use App\Models\User;
use App\Models\ZisTransaction;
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
});

function zis(object $t, string $kind, string $category, int $amount, array $extra = [])
{
    $boxId = app(\App\Services\Accounting\CashBoxService::class)->defaultFor($t->unit->id, 'cash')->id;

    return $t->actingAs($t->treasurer)->post(route('admin.zis.store'), [
        'unit_id' => $t->unit->id, 'kind' => $kind, 'category' => $category, 'transaction_date' => $t->today,
        'amount' => $amount, 'cash_box_id' => $boxId, 'party_type' => $kind === 'receipt' ? 'guardian' : 'miskin',
        'party_name' => 'Bapak Ahmad', ...$extra,
    ]);
}

test('saldo dijaga per kategori dan tercatat di Buku Kas Umum', function (): void {
    zis($this, 'receipt', 'zakat_mal', 1_000_000)->assertSessionHasNoErrors();
    zis($this, 'receipt', 'infaq', 300_000)->assertSessionHasNoErrors();

    // Infaq tidak bisa menutup penyaluran zakat mal, dan sebaliknya.
    zis($this, 'distribution', 'infaq', 400_000)->assertSessionHasErrors('amount');
    zis($this, 'distribution', 'zakat_mal', 600_000)->assertSessionHasNoErrors();
    // Golongan penerima harus asnaf, bukan asal dana.
    zis($this, 'distribution', 'zakat_mal', 1_000, ['party_type' => 'guardian'])->assertSessionHasErrors('party_type');

    expect(CashEntry::query()->count())->toBe(3);

    $this->actingAs($this->treasurer)->get(route('admin.zis.index', ['unit' => $this->unit->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/zis')
            ->where('balances.zakat_mal', 400_000)->where('balances.infaq', 300_000)->where('balances.zakat_fitrah', 0)
            ->where('summary.in', 1_300_000)->where('summary.out', 600_000)
            ->has('rows.data', 3));
});

test('penerimaan yang sudah disalurkan tidak bisa dibatalkan; dana ZIS tidak bisa dipakai di BKU umum', function (): void {
    zis($this, 'receipt', 'shodaqoh', 500_000);
    $receipt = ZisTransaction::query()->sole();
    zis($this, 'distribution', 'shodaqoh', 200_000);
    $out = ZisTransaction::query()->where('kind', 'distribution')->sole();

    $this->actingAs($this->treasurer)->post(route('admin.zis.cancel', $receipt), ['reason' => 'Salah'])->assertSessionHasErrors('reason');
    $this->actingAs($this->treasurer)->post(route('admin.cash-book.reverse', $out->cash_entry_id), ['reason' => 'Batal'])->assertSessionHasErrors('reason');

    $this->actingAs($this->treasurer)->post(route('admin.zis.cancel', $out), ['reason' => 'Penerima pindah'])->assertSessionHasNoErrors();
    $this->actingAs($this->treasurer)->post(route('admin.zis.cancel', $receipt), ['reason' => 'Salah input'])->assertSessionHasNoErrors();
    expect(ZisTransaction::query()->whereNotNull('cancelled_at')->count())->toBe(2);

    zis($this, 'receipt', 'shodaqoh', 100_000);
    $fund = CashAccount::query()->where('system_key', 'zis_shodaqoh')->sole();
    $power = CashAccount::query()->create(['unit_id' => $this->unit->id, 'name' => 'Listrik', 'direction' => 'out', 'is_active' => true]);
    $this->actingAs($this->treasurer)->post(route('admin.cash-book.expense'), [
        'unit_id' => $this->unit->id, 'cash_account_id' => $power->id, 'funding_account_id' => $fund->id,
        'cash_box_id' => app(\App\Services\Accounting\CashBoxService::class)->defaultFor($this->unit->id, 'cash')->id, 'amount' => 1_000, 'entry_date' => $this->today, 'description' => 'Bayar listrik',
    ])->assertSessionHasErrors('funding_account_id');
});
