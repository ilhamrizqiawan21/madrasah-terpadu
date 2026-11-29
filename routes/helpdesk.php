<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Http\Controllers\Admin\HelpdeskController;
use Illuminate\Support\Facades\Route;

/*
| Pengaduan & Pusat Bantuan. Dimuat di dalam grup /admin pada routes/web.php.
*/
Route::prefix('pengaduan')
    ->name('helpdesk.')
    ->controller(HelpdeskController::class)
    ->group(function (): void {
        Route::middleware('permission:'.Permission::StudentsView->value)->group(function (): void {
            Route::get('buat', 'create')->name('create');
            Route::post('buat', 'store')->name('store');
        });

        // Admin: semua unit; kepala unit: unitnya sendiri (dibatasi di controller).
        Route::middleware('permission:'.Permission::SettingsManage->value.'|'.Permission::HelpdeskRespond->value)->group(function (): void {
            Route::get('tanggapi', 'index')->name('index');
            Route::post('{ticket}/tanggapi', 'respond')->whereNumber('ticket')->name('respond');
        });
    });
