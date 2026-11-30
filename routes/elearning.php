<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\AssignmentController;
use App\Http\Controllers\Admin\ReportCardController;
use App\Http\Controllers\Admin\ReportClassController;
use App\Http\Controllers\Admin\ReportGradeController;
use Illuminate\Support\Facades\Route;

/*
| E-Learning hasil duplikasi alur aplikasi lama. Dimuat di dalam grup /admin pada routes/web.php.
*/
Route::middleware(['permission:'.Permission::StudentsView->value, 'feature:'.Feature::Assignments->value])
    ->prefix('e-learning')
    ->controller(AssignmentController::class)
    ->group(function (): void {
        Route::get('tugas', 'index')->name('assignments.index');
        Route::post('tugas', 'store')->name('assignments.store');
        Route::put('tugas/{assignment}', 'update')->whereNumber('assignment')->name('assignments.update');
        Route::delete('tugas/{assignment}', 'destroy')->whereNumber('assignment')->name('assignments.destroy');
        Route::get('tugas/{assignment}/lampiran', 'attachment')->whereNumber('assignment')->name('assignments.attachment');
        Route::get('tugas/{assignment}/pengumpulan', 'submissions')->whereNumber('assignment')->name('assignments.submissions');
        Route::put('tugas/{assignment}/nilai/{student}', 'grade')->whereNumber(['assignment', 'student'])->name('assignments.grade');
        Route::get('tugas/{assignment}/jawaban/{student}', 'answer')->whereNumber(['assignment', 'student'])->name('assignments.answer');
    });

Route::middleware(['permission:'.Permission::StudentsView->value, 'feature:'.Feature::ReportCards->value])
    ->prefix('e-learning')
    ->controller(ReportCardController::class)
    ->group(function (): void {
        Route::get('e-rapor', 'index')->name('report-cards.index');
        Route::post('e-rapor', 'store')->name('report-cards.store');
        Route::patch('e-rapor/{reportCard}/terbit', 'togglePublish')->whereNumber('reportCard')->name('report-cards.publish');
        Route::delete('e-rapor/{reportCard}', 'destroy')->whereNumber('reportCard')->name('report-cards.destroy');
        Route::get('e-rapor/{reportCard}/unduh', 'download')->whereNumber('reportCard')->name('report-cards.download');
    });

// Penilaian rapor format RDM (ADR-043, T-1802). Akses per penugasan diperiksa TeachingAssignmentPolicy.
Route::middleware(['permission:'.Permission::GradesView->value.'|'.Permission::GradesManage->value, 'feature:'.Feature::ReportCards->value])
    ->prefix('e-learning/penilaian-rapor')
    ->name('report-grades.')
    ->controller(ReportGradeController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{assignment}', 'show')->whereNumber('assignment')->name('show');
        Route::put('{assignment}/pengaturan', 'updateConfig')->whereNumber('assignment')->name('config.update');
        Route::post('{assignment}/lingkup-materi', 'storeScope')->whereNumber('assignment')->name('scopes.store');
        Route::put('{assignment}/lingkup-materi/{scope}', 'updateScope')->whereNumber(['assignment', 'scope'])->name('scopes.update');
        Route::delete('{assignment}/lingkup-materi/{scope}', 'destroyScope')->whereNumber(['assignment', 'scope'])->name('scopes.destroy');
        Route::put('{assignment}/nilai', 'updateScores')->whereNumber('assignment')->middleware('throttle:60,1')->name('scores.update');
        Route::put('{assignment}/deskripsi/{student}', 'updateDescription')->whereNumber(['assignment', 'student'])->name('descriptions.update');
        Route::post('{assignment}/kirim', 'submit')->whereNumber('assignment')->name('submit');
        Route::delete('{assignment}/kirim', 'reopen')->whereNumber('assignment')->name('reopen');
        Route::get('{assignment}/ekspor-rdm', 'exportRdm')->whereNumber('assignment')->name('export-rdm');
    });

// Rapor kelas untuk wali kelas (ADR-043, T-1804). Akses per rombel diperiksa ClassroomPolicy.
Route::middleware(['permission:'.Permission::GradesView->value.'|'.Permission::GradesManage->value, 'feature:'.Feature::ReportCards->value])
    ->prefix('e-learning/rapor-kelas')
    ->name('report-classes.')
    ->controller(ReportClassController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::put('{classroom}/kehadiran', 'updateRecords')->whereNumber('classroom')->name('records.update');
        Route::post('{classroom}/kunci', 'lock')->whereNumber('classroom')->name('lock');
        Route::delete('{classroom}/kunci', 'unlock')->whereNumber('classroom')->name('unlock');
        Route::get('{classroom}/cetak', 'print')->whereNumber('classroom')->name('print');
        Route::get('{classroom}/leger', 'ledger')->whereNumber('classroom')->name('ledger');
        Route::put('{classroom}/pengaturan-cetak', 'updateSettings')->whereNumber('classroom')->name('settings.update');
        Route::post('{classroom}/terbitkan', 'publish')->whereNumber('classroom')->middleware('throttle:6,1')->name('publish');
    });
