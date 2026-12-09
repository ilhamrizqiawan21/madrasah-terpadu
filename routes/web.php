<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Admin\ComingSoonController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\SchoolContextController;
use App\Http\Controllers\BrandingAssetController;
use App\Http\Controllers\Canteen\CanteenPosController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Gate\GateController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\SiteAppController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SitePpdbController;
use App\Http\Controllers\Webhooks\MidtransWebhookController;
use Illuminate\Support\Facades\Route;

// Tidak ada halaman depan publik: tamu berakhir di login, pengguna di beranda sesuai peran.
// Situs publik sekolah (Website Sekolah). Halaman bebas (/{slug}) didaftarkan paling akhir.
Route::get('/', [SiteController::class, 'home'])->name('home');
Route::controller(SiteController::class)->name('site.')->group(function (): void {
    Route::get('berita', 'posts')->name('posts');
    Route::get('berita/{slug}', 'post')->where('slug', '[a-z0-9-]+')->name('post');
    Route::get('agenda', 'events')->name('events');
    Route::get('galeri', 'gallery')->name('gallery');
    Route::get('unduhan', 'downloads')->name('downloads');
    Route::get('unduhan/{download}/berkas', 'download')->whereNumber('download')->middleware('throttle:60,1')->name('download');
    Route::get('sitemap.xml', 'sitemap')->name('sitemap');
});

// Aplikasi Android (TWA). Unduhan dibatasi per IP agar berkas ±3 MB tidak dipakai menghabiskan bandwidth.
Route::get('aplikasi', [SiteAppController::class, 'show'])->name('site.app');
Route::get('aplikasi/unduh', [SiteAppController::class, 'download'])->middleware('throttle:10,1')->name('site.app.download');

// PPDB di situs publik (ADR-039).
Route::controller(SitePpdbController::class)->prefix('ppdb')->name('site.ppdb.')->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('daftar', 'create')->name('create');
    Route::post('daftar', 'store')->middleware('throttle:5,1')->name('store');
    Route::get('daftar/berhasil', 'registered')->name('registered');
    Route::get('cek', 'check')->name('check');
    Route::post('cek', 'lookup')->middleware('throttle:10,1')->name('lookup');
    Route::post('bayar', 'pay')->middleware('throttle:5,1')->name('pay');
    Route::get('bayar/{paymentOrder:order_id}', 'showPayment')->middleware('throttle:30,1')->name('pay.show');
});

Route::get('branding/{asset}', BrandingAssetController::class)
    ->whereIn('asset', ['logo', 'favicon'])
    ->name('branding.show');

Route::get('manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('sw.js', [PwaController::class, 'serviceWorker'])->name('pwa.sw');

// Notifikasi Midtrans (T-703): tanpa sesi/CSRF, dibuktikan signature (PAYMENTS §4).
Route::post('webhooks/midtrans', MidtransWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.midtrans');

Route::middleware(['auth:web'])->group(function (): void {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::middleware('throttle:30,1')->group(function (): void {
        Route::post('push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscriptions.store');
        Route::delete('push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.subscriptions.destroy');
    });

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('role:'.implode('|', array_map(fn (Role $role): string => $role->value, Role::adminArea())))
        ->group(function (): void {
            Route::get('/', AdminDashboardController::class)->name('dashboard');
            Route::post('context', SchoolContextController::class)->name('context.update');

            require __DIR__.'/students.php';
            require __DIR__.'/guardians.php';
            require __DIR__.'/attendance.php';

            // Modul belum dibangun: nama rute lama dipertahankan, isinya halaman "sedang disiapkan" (ADR-028).
            Route::get('segera/{module}', ComingSoonController::class)
                ->where('module', '[a-z0-9-]+')
                ->name('soon');

            require __DIR__.'/behavior.php';
            require __DIR__.'/habits.php';
            require __DIR__.'/quran.php';
            require __DIR__.'/reports.php';

            require __DIR__.'/users.php';
            require __DIR__.'/admin-settings.php';
            require __DIR__.'/academic-years.php';
            require __DIR__.'/classrooms.php';
            require __DIR__.'/academic.php';
            require __DIR__.'/cbt.php';
            require __DIR__.'/character.php';
            require __DIR__.'/billing.php';
            require __DIR__.'/elearning.php';
            require __DIR__.'/staff-attendance.php';
            require __DIR__.'/dormitory.php';
            require __DIR__.'/ppdb.php';
            require __DIR__.'/helpdesk.php';
            require __DIR__.'/facilities.php';
            require __DIR__.'/wallet.php';
            require __DIR__.'/cooperative.php';
            require __DIR__.'/website.php';
        });

    Route::prefix('siswa')
        ->name('student.')
        ->middleware('role:'.Role::Student->value)
        ->group(function (): void {
            require __DIR__.'/student.php';
        });

    Route::prefix('wali')
        ->name('guardian.')
        ->middleware('role:'.Role::Guardian->value)
        ->group(function (): void {
            require __DIR__.'/guardian.php';
        });

    Route::prefix('gerbang')
        ->name('gate.')
        ->middleware([
            'role:'.implode('|', [Role::GateOfficer->value, Role::Admin->value]),
            'feature:'.Feature::Attendance->value,
        ])
        ->controller(GateController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('foto/{student}', 'photo')->whereNumber('student')->name('photo');
            Route::get('foto-pegawai/{staffUser}', 'staffPhoto')->whereNumber('staffUser')->name('staff-photo');
            Route::post('scan', 'scan')
                ->middleware('throttle:300,1')
                ->name('scan');
            // ADR-038 & ADR-071: hubungkan kartu RFID belum terdaftar/dicabut langsung dari gerbang.
            Route::get('cari-siswa', 'searchStudents')
                ->middleware(['permission:'.Permission::StudentsManage->value, 'throttle:60,1'])
                ->name('students.search');
            Route::get('cari-pegawai', 'searchStaff')
                ->middleware(['permission:'.Permission::UsersManage->value, 'throttle:60,1'])
                ->name('staff.search');
            Route::post('hubungkan-kartu', 'linkRfid')
                ->middleware(['permission:'.Permission::StudentsManage->value.'|'.Permission::UsersManage->value, 'throttle:30,1'])
                ->name('cards.link');
        });

    Route::prefix('kantin')
        ->name('canteen.')
        ->controller(CanteenPosController::class)
        ->middleware('role:'.implode('|', [
            Role::CanteenCashier->value,
            Role::Treasurer->value,
            Role::Admin->value,
        ]))
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('scan', 'lookup')->middleware('throttle:120,1')->name('lookup');
            Route::post('transaksi', 'purchase')->middleware('throttle:120,1')->name('purchase');
            Route::post('tukar-poin', 'redeemPoints')->middleware('throttle:60,1')->name('redeem-points');
            Route::post('transaksi/{transaction}/balik', 'reverse')->middleware('throttle:30,1')->name('reverse');
        });
});

require __DIR__.'/exam.php';
require __DIR__.'/settings.php';

// Halaman situs dari Website Sekolah > Halaman (mis. /profil-sekolah). Harus paling akhir.
Route::get('{slug}', [SiteController::class, 'page'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('site.page');
