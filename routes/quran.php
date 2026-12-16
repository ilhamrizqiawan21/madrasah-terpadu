<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\MemorizationController;
use App\Http\Controllers\Admin\MemorizationMaterialController;
use App\Http\Controllers\Admin\MemorizationTargetController;
use App\Http\Controllers\Admin\PibController;
use App\Http\Controllers\Admin\RubricController;
use App\Http\Controllers\Admin\SurahController;
use Illuminate\Support\Facades\Route;

Route::prefix('hafalan')
    ->name('quran.')
    ->middleware('feature:'.Feature::Quran->value)
    ->group(function (): void {
        Route::get('/', [MemorizationController::class, 'index'])
            ->middleware('permission:'.Permission::QuranView->value)
            ->name('index');
        Route::post('/', [MemorizationController::class, 'store'])
            ->middleware('permission:'.Permission::QuranRecord->value)
            ->name('store');

        Route::get('surat', [SurahController::class, 'index'])
            ->middleware('permission:'.Permission::QuranManage->value)
            ->name('surahs.index');

        Route::prefix('materi')
            ->name('materials.')
            ->middleware('permission:'.Permission::QuranManage->value)
            ->controller(MemorizationMaterialController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('{material}', 'update')->whereNumber('material')->name('update');
                Route::patch('{material}/status', 'toggle')->whereNumber('material')->name('toggle');
                Route::delete('{material}', 'destroy')->whereNumber('material')->name('destroy');
            });

        Route::prefix('target')
            ->name('targets.')
            ->middleware('permission:'.Permission::QuranManage->value)
            ->controller(MemorizationTargetController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('{target}', 'update')->whereNumber('target')->name('update');
                Route::patch('{target}/status', 'toggle')->whereNumber('target')->name('toggle');
                Route::delete('{target}', 'destroy')->whereNumber('target')->name('destroy');
            });

        Route::prefix('rubrik')
            ->name('rubrics.')
            ->middleware('permission:'.Permission::QuranManage->value)
            ->controller(RubricController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('{version}/terbitkan', 'publish')->whereNumber('version')->name('publish');
                Route::post('{rubric}/draf', 'createDraft')->whereNumber('rubric')->name('draft');
            });

        Route::prefix('pib')
            ->name('pib.')
            ->controller(PibController::class)
            ->group(function (): void {
                Route::get('/', 'index')
                    ->middleware('permission:'.Permission::QuranView->value)
                    ->name('index');
                Route::post('bab', 'storeChapter')
                    ->middleware('permission:'.Permission::QuranManage->value)
                    ->name('chapters.store');
                Route::post('subbab', 'storeSubchapter')
                    ->middleware('permission:'.Permission::QuranManage->value)
                    ->name('subchapters.store');
                Route::post('materi', 'storeMaterial')
                    ->middleware('permission:'.Permission::QuranManage->value)
                    ->name('materials.store');
                Route::middleware('permission:'.Permission::QuranManage->value)->group(function (): void {
                    Route::put('bab/{chapter}', 'updateChapter')->whereNumber('chapter')->name('chapters.update');
                    Route::delete('bab/{chapter}', 'destroyChapter')->whereNumber('chapter')->name('chapters.destroy');
                    Route::put('subbab/{subchapter}', 'updateSubchapter')->whereNumber('subchapter')->name('subchapters.update');
                    Route::delete('subbab/{subchapter}', 'destroySubchapter')->whereNumber('subchapter')->name('subchapters.destroy');
                    Route::put('materi/{material}', 'updateMaterial')->whereNumber('material')->name('materials.update');
                    Route::delete('materi/{material}', 'destroyMaterial')->whereNumber('material')->name('materials.destroy');
                });
                Route::post('nilai', 'storeScore')
                    ->middleware('permission:'.Permission::QuranRecord->value)
                    ->name('scores.store');
            });
    });
