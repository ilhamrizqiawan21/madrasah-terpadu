<?php

declare(strict_types=1);

namespace App\Services\Cooperative;

use App\Models\CooperativeProduct;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Master barang koperasi. Riwayat penjualan menyimpan salinan nama, ukuran & harga,
 * jadi barang boleh diubah atau dihapus tanpa merusak laporan.
 */
final class CooperativeProductService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{unit_id: int, product_category_id: int, name: string, size: string, price: int, stock: int, is_active: bool}  $data
     */
    public function save(?CooperativeProduct $product, array $data, User $actor): CooperativeProduct
    {
        return DB::transaction(function () use ($product, $data, $actor): CooperativeProduct {
            $before = $product?->only(array_keys($data));
            $model = $product ?? new CooperativeProduct;
            $model->fill($data)->save();
            $this->audit->record('cooperative_product.'.($before === null ? 'created' : 'updated'), $model, $before, $model->only(array_keys($data)), $actor->id);

            return $model;
        });
    }

    public function delete(CooperativeProduct $product, User $actor): void
    {
        DB::transaction(function () use ($product, $actor): void {
            $this->audit->record('cooperative_product.deleted', $product, $product->only(['unit_id', 'name', 'size', 'price', 'stock']), null, $actor->id);
            $product->delete();
        });
    }
}
