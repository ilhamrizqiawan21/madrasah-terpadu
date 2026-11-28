<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Http\Controllers\Admin\Website\WebsiteDownloadController;
use App\Http\Controllers\Admin\Website\WebsiteEventController;
use App\Http\Controllers\Admin\Website\WebsiteGalleryController;
use App\Http\Controllers\Admin\Website\WebsiteMenuController;
use App\Http\Controllers\Admin\Website\WebsitePageController;
use App\Http\Controllers\Admin\Website\WebsitePostController;
use App\Http\Controllers\Admin\Website\WebsiteSeoController;
use Illuminate\Support\Facades\Route;

/*
| Website Sekolah (ADR-033). Dimuat di dalam grup /admin pada routes/web.php. Semua aksi: website.manage.
*/
Route::prefix('website')
    ->name('website.')
    ->middleware('permission:'.Permission::WebsiteManage->value)
    ->group(function (): void {
        Route::controller(WebsiteMenuController::class)->group(function (): void {
            Route::get('menu', 'index')->name('menus.index');
            Route::post('menu', 'store')->name('menus.store');
            Route::put('menu/{menu}', 'update')->whereNumber('menu')->name('menus.update');
            Route::delete('menu/{menu}', 'destroy')->whereNumber('menu')->name('menus.destroy');
        });

        Route::controller(WebsitePageController::class)->group(function (): void {
            Route::get('halaman', 'index')->name('pages.index');
            Route::get('halaman/baru', 'create')->name('pages.create');
            Route::post('halaman', 'store')->name('pages.store');
            Route::get('halaman/{page}', 'edit')->whereNumber('page')->name('pages.edit');
            Route::put('halaman/{page}', 'update')->whereNumber('page')->name('pages.update');
            Route::delete('halaman/{page}', 'destroy')->whereNumber('page')->name('pages.destroy');
            Route::post('halaman/gambar', 'uploadImage')->middleware('throttle:60,1')->name('pages.image');
            Route::post('halaman/pratinjau', 'preview')->middleware('throttle:120,1')->name('pages.preview');
        });

        Route::controller(WebsiteEventController::class)->group(function (): void {
            Route::get('agenda', 'index')->name('events.index');
            Route::post('agenda', 'store')->name('events.store');
            Route::put('agenda/{event}', 'update')->whereNumber('event')->name('events.update');
            Route::delete('agenda/{event}', 'destroy')->whereNumber('event')->name('events.destroy');
        });

        Route::controller(WebsitePostController::class)->group(function (): void {
            Route::get('berita', 'index')->name('posts.index');
            Route::post('berita', 'store')->name('posts.store');
            Route::post('berita/{post}', 'update')->whereNumber('post')->name('posts.update');
            Route::delete('berita/{post}', 'destroy')->whereNumber('post')->name('posts.destroy');
        });

        Route::controller(WebsiteGalleryController::class)->group(function (): void {
            Route::get('galeri', 'index')->name('gallery.index');
            Route::post('galeri', 'store')->name('gallery.store');
            Route::post('galeri/{item}', 'update')->whereNumber('item')->name('gallery.update');
            Route::delete('galeri/{item}', 'destroy')->whereNumber('item')->name('gallery.destroy');
        });

        Route::controller(WebsiteDownloadController::class)->group(function (): void {
            Route::get('unduhan', 'index')->name('downloads.index');
            Route::post('unduhan', 'store')->name('downloads.store');
            Route::post('unduhan/{download}', 'update')->whereNumber('download')->name('downloads.update');
            Route::delete('unduhan/{download}', 'destroy')->whereNumber('download')->name('downloads.destroy');
        });

        Route::get('seo', [WebsiteSeoController::class, 'edit'])->name('seo.edit');
        Route::put('seo', [WebsiteSeoController::class, 'update'])->name('seo.update');
    });
