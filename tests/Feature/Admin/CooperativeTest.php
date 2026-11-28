<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\CooperativeProduct;
use App\Models\CooperativeSale;
use App\Models\Invoice;
use App\Models\ProductCategory;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Features\FeatureFlags;
use App\Services\Wallet\WalletService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->treasurer = User::factory()->create();
    $this->treasurer->assignRole(RoleEnum::Treasurer->value);
    app(FeatureFlags::class)->update([Feature::Billing->value => true, Feature::Wallet->value => true], $this->treasurer);
    $this->unit = Unit::factory()->create(['code' => 'MI']);
    $this->category = ProductCategory::query()->create(['unit_id' => $this->unit->id, 'module' => 'cooperative', 'name' => 'Seragam']);
    $this->student = Student::factory()->create(['unit_id' => $this->unit->id, 'status' => StudentStatus::Active]);
});

function coopProduct(object $test, array $overrides = []): CooperativeProduct
{
    return CooperativeProduct::query()->create([
        'unit_id' => $test->unit->id, 'product_category_id' => $test->category->id, 'name' => 'Seragam Batik',
        'size' => 'M', 'price' => 150_000, 'stock' => 5, 'is_active' => true, ...$overrides,
    ]);
}

test('barang koperasi: unit mengikuti kategori, nama+ukuran unik, kategori kantin ditolak, kasir kantin 403', function (): void {
    $data = ['product_category_id' => $this->category->id, 'name' => 'Seragam Batik', 'size' => 'M', 'price' => 150000, 'stock' => 10, 'is_active' => '1'];
    $this->actingAs($this->treasurer)->post(route('admin.cooperative-products.store'), $data)->assertSessionHasNoErrors();
    $this->actingAs($this->treasurer)->post(route('admin.cooperative-products.store'), $data)->assertSessionHasErrors('size');
    $this->actingAs($this->treasurer)->post(route('admin.cooperative-products.store'), [...$data, 'size' => 'L'])->assertSessionHasNoErrors();

    $canteen = ProductCategory::query()->create(['unit_id' => $this->unit->id, 'module' => 'canteen', 'name' => 'Minuman']);
    $this->actingAs($this->treasurer)->post(route('admin.cooperative-products.store'), [...$data, 'product_category_id' => $canteen->id, 'size' => 'S'])
        ->assertSessionHasErrors('product_category_id');

    expect(CooperativeProduct::query()->count())->toBe(2)
        ->and(CooperativeProduct::query()->first()->unit_id)->toBe($this->unit->id);

    $this->actingAs($this->treasurer)->delete(route('admin.canteen-categories.destroy', $this->category))->assertSessionHasErrors('master');
    $this->actingAs($this->treasurer)->get(route('admin.cooperative-products.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $cashier = User::factory()->create();
    $cashier->assignRole(RoleEnum::CanteenCashier->value);
    $this->actingAs($cashier)->get(route('admin.cooperative-products.index'))->assertForbidden();
});

test('jual potong saldo: saldo & stok berkurang tanpa memakai batas jajan harian; batal mengembalikan keduanya', function (): void {
    $wallets = app(WalletService::class);
    $wallets->topUp($this->student, 400_000, 'topup-coop-1', $this->treasurer);
    Wallet::query()->where('student_id', $this->student->id)->update(['daily_limit' => 20_000]);
    $product = coopProduct($this);

    $this->actingAs($this->treasurer)->post(route('admin.cooperative-sales.store'), [
        'student_id' => $this->student->id, 'cooperative_product_id' => $product->id, 'qty' => 2, 'payment_method' => 'wallet',
    ])->assertSessionHasNoErrors();

    $sale = CooperativeSale::query()->sole();
    $wallet = Wallet::query()->where('student_id', $this->student->id)->sole();
    expect($sale->total)->toBe(300_000)
        ->and($wallet->balance)->toBe(100_000)
        ->and($product->fresh()->stock)->toBe(3)
        ->and($wallets->spentTodayWita($wallet))->toBe(0);

    // Saldo kurang → ditolak, tidak ada yang berubah.
    $this->actingAs($this->treasurer)->post(route('admin.cooperative-sales.store'), [
        'student_id' => $this->student->id, 'cooperative_product_id' => $product->id, 'qty' => 1, 'payment_method' => 'wallet',
    ])->assertSessionHasErrors('payment_method');
    expect(CooperativeSale::query()->count())->toBe(1)->and($product->fresh()->stock)->toBe(3);

    $this->actingAs($this->treasurer)->post(route('admin.cooperative-sales.cancel', $sale), ['reason' => 'Salah ukuran'])->assertSessionHasNoErrors();
    expect($wallet->fresh()->balance)->toBe(400_000)
        ->and($product->fresh()->stock)->toBe(5)
        ->and($sale->fresh()->cancelled_at)->not->toBeNull()
        ->and($wallets->spentTodayWita($wallet->fresh()))->toBe(0);

    $this->actingAs($this->treasurer)->post(route('admin.cooperative-sales.cancel', $sale), ['reason' => 'Lagi'])->assertSessionHasErrors('sale');
});

test('jual jadi tagihan: tagihan belum lunas terbit; stok kurang ditolak; tagihan dibayar tidak bisa dibatalkan; laporan', function (): void {
    $product = coopProduct($this, ['stock' => 3]);

    $this->actingAs($this->treasurer)->post(route('admin.cooperative-sales.store'), [
        'student_id' => $this->student->id, 'cooperative_product_id' => $product->id, 'qty' => 4, 'payment_method' => 'invoice',
    ])->assertSessionHasErrors('qty');

    $this->actingAs($this->treasurer)->post(route('admin.cooperative-sales.store'), [
        'student_id' => $this->student->id, 'cooperative_product_id' => $product->id, 'qty' => 1, 'payment_method' => 'invoice',
    ])->assertSessionHasNoErrors();

    $sale = CooperativeSale::query()->sole();
    $invoice = Invoice::query()->findOrFail($sale->invoice_id);
    expect($invoice->amount)->toBe(150_000)
        ->and($invoice->status)->toBe(InvoiceStatus::Unpaid)
        ->and($invoice->feeType->name)->toBe('Koperasi & Seragam')
        ->and($product->fresh()->stock)->toBe(2);

    $this->actingAs($this->treasurer)->get(route('admin.reports.cooperative.index'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/cooperative')
            ->where('summary.revenue', 150_000)->where('summary.invoice', 150_000)->where('summary.count', 1)
            ->where('topItems.0.label', 'Seragam Batik M'));
    $this->actingAs($this->treasurer)->get(route('admin.reports.cooperative.index', ['export' => 'excel']))->assertOk();

    $invoice->update(['paid_total' => 50_000, 'status' => InvoiceStatus::Partial]);
    $this->actingAs($this->treasurer)->post(route('admin.cooperative-sales.cancel', $sale), ['reason' => 'Batal'])->assertSessionHasErrors('sale');
    expect($sale->fresh()->cancelled_at)->toBeNull()->and($product->fresh()->stock)->toBe(2);

    $this->actingAs($this->treasurer)->get(route('admin.cooperative-sales.index'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/cooperative/sales')
            ->where('rows.data.0.item', 'Seragam Batik M')->where('products.0.stock', 2));
});
