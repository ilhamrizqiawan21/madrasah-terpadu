<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\CooperativeController;
use App\Http\Controllers\Admin\CooperativeReportController;
use Illuminate\Support\Facades\Route;

/*
| Fasilitas > Produk & Penjualan Koperasi, Laporan > Penjualan Koperasi & Seragam.
| Dimuat di dalam grup /admin pada routes/web.php. Modul uang: ikut kunci fitur tagihan.
*/
Route::prefix('koperasi')
    ->controller(CooperativeController::class)
    ->middleware(['permission:'.Permission::CooperativeManage->value, 'feature:'.Feature::Billing->value])
    ->group(function (): void {
        Route::get('barang', 'products')->name('cooperative-products.index');
        Route::get('barang/pdf', 'productsPdf')->name('cooperative-products.pdf');
        Route::post('barang', 'storeProduct')->name('cooperative-products.store');
        Route::put('barang/{product}', 'updateProduct')->whereNumber('product')->name('cooperative-products.update');
        Route::delete('barang/{product}', 'destroyProduct')->whereNumber('product')->name('cooperative-products.destroy');

        Route::get('penjualan', 'sales')->name('cooperative-sales.index');
        Route::post('penjualan', 'storeSale')->middleware('throttle:60,1')->name('cooperative-sales.store');
        Route::post('penjualan/{sale}/batal', 'cancelSale')->whereNumber('sale')->name('cooperative-sales.cancel');
    });

Route::get('laporan/koperasi', [CooperativeReportController::class, 'index'])
    ->middleware(['permission:'.Permission::ReportsView->value.'|'.Permission::CooperativeManage->value, 'feature:'.Feature::Billing->value])
    ->name('reports.cooperative.index');
