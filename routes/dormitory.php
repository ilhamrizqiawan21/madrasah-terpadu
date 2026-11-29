<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\BoardingPassController;
use App\Http\Controllers\Admin\DormitoryController;
use Illuminate\Support\Facades\Route;

/*
| Asrama (T-1606): kamar dan penempatan siswa, di balik kunci fitur dormitory.
*/
Route::middleware(['permission:'.Permission::StudentsManage->value, 'feature:'.Feature::Dormitory->value])
    ->prefix('kesiswaan/asrama')
    ->name('dormitory.')
    ->controller(DormitoryController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('kamar', 'storeRoom')->name('rooms.store');
        Route::put('kamar/{room}', 'updateRoom')->whereNumber('room')->name('rooms.update');
        Route::delete('kamar/{room}', 'destroyRoom')->whereNumber('room')->name('rooms.destroy');
        Route::post('kamar/{room}/penghuni', 'placeStudent')->whereNumber('room')->name('placements.store');
        Route::post('penempatan/{placement}/keluar', 'endPlacement')->whereNumber('placement')->name('placements.end');
    });

Route::middleware('permission:'.Permission::StudentsManage->value)
    ->prefix('kesiswaan/izin-pulang')
    ->name('boarding-passes.')
    ->controller(BoardingPassController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{boardingPass}/cetak', 'pdf')->whereNumber('boardingPass')->name('pdf');
        Route::post('{boardingPass}/kembali', 'markReturned')->whereNumber('boardingPass')->name('return');
        Route::post('{boardingPass}/batal', 'cancel')->whereNumber('boardingPass')->name('cancel');
    });
