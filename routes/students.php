<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Http\Controllers\Admin\AlumniTracerController;
use App\Http\Controllers\Admin\PromotionDecisionController;
use App\Http\Controllers\Admin\StudentCardController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Admin\StudentMutationController;
use App\Http\Controllers\Admin\StudentProfileController;
use App\Http\Controllers\Admin\StudentPromotionController;
use Illuminate\Support\Facades\Route;

/*
| Siswa + enrollment (T-205). Dimuat di dalam grup /admin pada routes/web.php.
| Lihat: students.view; tulis: students.manage. Hapus = soft delete (arahan pemilik 2026-11-30), riwayat tetap ada.
*/
Route::prefix('siswa')
    ->name('students.')
    ->controller(StudentController::class)
    ->group(function (): void {
        Route::middleware('permission:'.Permission::StudentsView->value)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('{student}/foto', 'photo')->whereNumber('student')->name('photo');
            Route::get('{student}', StudentProfileController::class)->whereNumber('student')->name('show');
        });

        Route::middleware('permission:'.Permission::StudentsManage->value)->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::put('{student}', 'update')->whereNumber('student')->name('update');
            Route::patch('{student}/status', 'updateStatus')->whereNumber('student')->name('status.update');
            Route::delete('{student}', 'destroy')->whereNumber('student')->name('destroy');

            Route::post('kartu/cetak', [StudentCardController::class, 'printClassroom'])
                ->name('cards.print-classroom');

            Route::prefix('{student}/kartu')
                ->whereNumber('student')
                ->name('cards.')
                ->controller(StudentCardController::class)
                ->group(function (): void {
                    Route::post('qr', 'issueQr')->name('qr.issue');
                    Route::post('rfid', 'registerRfid')->name('rfid.register');
                    Route::delete('rfid', 'destroyRfid')->name('rfid.destroy');
                    Route::post('cetak', 'printSingle')->name('print');
                    Route::delete('/', 'revoke')->name('revoke');
                });
        });
    });

/*
| Impor Excel siswa + wali (T-207). Bisa membuat akun wali, jadi butuh students.manage dan guardians.manage.
| Berkas unggahan dikenal lewat sesi, bukan id di URL.
*/
Route::prefix('siswa/impor')
    ->name('students.import.')
    ->controller(StudentImportController::class)
    ->middleware([
        'permission:'.Permission::StudentsManage->value,
        'permission:'.Permission::GuardiansManage->value,
    ])
    ->group(function (): void {
        Route::get('/', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::delete('/', 'destroy')->name('destroy');
        Route::get('template', 'template')->name('template');
        Route::get('pratinjau', 'preview')->name('preview');
        Route::post('simpan', 'commit')->name('commit');
        Route::get('hasil', 'result')->name('result');
    });

/*
| Kenaikan kelas massal & mutasi siswa (T-212).
*/
// U-15: wali kelas memutuskan kenaikan/kelulusan rombelnya (cek wali kelas di service).
Route::middleware('permission:'.Permission::CbtTeach->value)->group(function (): void {
    Route::get('siswa/keputusan-kenaikan', [PromotionDecisionController::class, 'index'])->name('students.promotion-decisions.index');
    Route::post('siswa/keputusan-kenaikan/{classroom}', [PromotionDecisionController::class, 'save'])->whereNumber('classroom')->name('students.promotion-decisions.save');
});
Route::middleware('permission:'.Permission::StudentsManage->value)->group(function (): void {
    Route::post('siswa/keputusan-kenaikan/buka', [PromotionDecisionController::class, 'open'])->name('students.promotion-decisions.open');
    Route::post('siswa/keputusan-kenaikan/{classroom}/buka-kembali', [PromotionDecisionController::class, 'reopen'])->whereNumber('classroom')->name('students.promotion-decisions.reopen');
});

// Kepala unit meninjau halaman kenaikan kelas (hanya lihat); proses oleh pengelola data siswa.
Route::get('siswa/kenaikan-kelas', [StudentPromotionController::class, 'index'])
    ->middleware('permission:'.Permission::StudentsManage->value.'|'.Permission::StudentsReview->value)
    ->name('students.promotions.index');

Route::middleware('permission:'.Permission::StudentsManage->value)->group(function (): void {
    Route::prefix('siswa/kenaikan-kelas')
        ->name('students.promotions.')
        ->controller(StudentPromotionController::class)
        ->group(function (): void {
            Route::post('/', 'store')->name('store');
        });

    Route::prefix('siswa/mutasi')
        ->name('students.mutations.')
        ->controller(StudentMutationController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('masuk', 'storeIn')->name('store-in');
            Route::post('keluar', 'storeOut')->name('store-out');
        });
});

// Data & Survei Alumni (tracer study, alur aplikasi lama).
Route::middleware('permission:'.Permission::StudentsManage->value)
    ->prefix('alumni')
    ->name('alumni.')
    ->controller(AlumniTracerController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('survei', 'create')->name('create');
        Route::post('survei', 'store')->name('store');
        Route::delete('{response}', 'destroy')->whereNumber('response')->name('destroy');
    });
