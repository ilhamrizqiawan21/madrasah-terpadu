<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Http\Controllers\Admin\BookCategoryController;
use App\Http\Controllers\Admin\BookController;
use App\Http\Controllers\Admin\BookLoanController;
use App\Http\Controllers\Admin\InventoryAssetController;
use App\Http\Controllers\Admin\TransportRouteController;
use App\Http\Controllers\Admin\TransportVehicleController;
use Illuminate\Support\Facades\Route;

/*
| Fasilitas: Inventaris, Perpustakaan, dan Antar-Jemput. Dimuat di dalam grup /admin pada routes/web.php.
*/
Route::prefix('fasilitas')
    ->middleware('permission:'.Permission::SettingsManage->value)
    ->group(function (): void {
        Route::prefix('inventaris')
            ->name('inventory.')
            ->controller(InventoryAssetController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('{asset}', 'update')->whereNumber('asset')->name('update');
                Route::delete('{asset}', 'destroy')->whereNumber('asset')->name('destroy');
            });

        Route::prefix('kategori-buku')
            ->name('book-categories.')
            ->controller(BookCategoryController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('{category}', 'update')->whereNumber('category')->name('update');
                Route::delete('{category}', 'destroy')->whereNumber('category')->name('destroy');
            });

        Route::prefix('katalog-buku')
            ->name('books.')
            ->controller(BookController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('{book}', 'update')->whereNumber('book')->name('update');
                Route::delete('{book}', 'destroy')->whereNumber('book')->name('destroy');
            });

        Route::prefix('peminjaman-buku')
            ->name('book-loans.')
            ->controller(BookLoanController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::post('{loan}/kembali', 'returnBook')->whereNumber('loan')->name('return');
            });

        Route::prefix('armada')
            ->name('transport-vehicles.')
            ->controller(TransportVehicleController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('{vehicle}', 'update')->whereNumber('vehicle')->name('update');
                Route::delete('{vehicle}', 'destroy')->whereNumber('vehicle')->name('destroy');
            });

        Route::prefix('rute-antar-jemput')
            ->name('transport-routes.')
            ->controller(TransportRouteController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('{route}', 'update')->whereNumber('route')->name('update');
                Route::delete('{route}', 'destroy')->whereNumber('route')->name('destroy');
                Route::post('{route}/peserta', 'addPassenger')->whereNumber('route')->name('passengers.store');
                Route::delete('peserta/{passenger}', 'removePassenger')->whereNumber('passenger')->name('passengers.destroy');
            });
    });
