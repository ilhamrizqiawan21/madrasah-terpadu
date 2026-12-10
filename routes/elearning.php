<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\AssignmentController;
use App\Http\Controllers\Admin\ReportClassController;
use App\Http\Controllers\Admin\ReportGradeController;
use App\Http\Controllers\Admin\ReportMonitorController;
use App\Http\Controllers\Admin\ReportRemedialController;
use App\Http\Controllers\Admin\ReportRemedialReportController;
use App\Http\Controllers\Admin\ReportSettingController;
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

// E-Rapor format RDM, alur rapor-sts (ADR-043). Akses per penugasan/rombel diperiksa policy.
$gradesAny = Permission::GradesView->value.'|'.Permission::GradesManage->value.'|'.Permission::GradesMonitor->value;

// Guru: Penilaian → Bobot / Sumatif / Tes → Kirim.
Route::middleware(['permission:'.$gradesAny, 'feature:'.Feature::ReportCards->value])
    ->prefix('e-learning/penilaian-rapor')
    ->name('report-grades.')
    ->controller(ReportGradeController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{assignment}', 'show')->whereNumber('assignment')->name('show');
        Route::get('{assignment}/bobot', 'weights')->whereNumber('assignment')->name('weights');
        Route::put('{assignment}/bobot', 'updateConfig')->whereNumber('assignment')->name('config.update');
        Route::get('{assignment}/sumatif', 'summative')->whereNumber('assignment')->name('summative');
        Route::post('{assignment}/sumatif', 'storeScope')->whereNumber('assignment')->middleware('throttle:60,1')->name('scopes.store');
        Route::put('{assignment}/sumatif/{scope}', 'updateScope')->whereNumber(['assignment', 'scope'])->middleware('throttle:60,1')->name('scopes.update');
        Route::delete('{assignment}/sumatif/{scope}', 'destroyScope')->whereNumber(['assignment', 'scope'])->name('scopes.destroy');
        Route::get('{assignment}/sumatif/template', 'summativeTemplate')->whereNumber('assignment')->name('summative.template');
        Route::post('{assignment}/sumatif/impor', 'summativeImport')->whereNumber('assignment')->middleware('throttle:10,1')->name('summative.import');
        Route::get('{assignment}/tes/template', 'testsTemplate')->whereNumber('assignment')->name('tests.template');
        Route::post('{assignment}/tes/impor', 'testsImport')->whereNumber('assignment')->middleware('throttle:10,1')->name('tests.import');
        Route::get('{assignment}/tes', 'tests')->whereNumber('assignment')->name('tests');
        Route::put('{assignment}/tes', 'updateTests')->whereNumber('assignment')->middleware('throttle:60,1')->name('tests.update');
        Route::put('{assignment}/capaian/{student}', 'updateDescription')->whereNumber(['assignment', 'student'])->name('descriptions.update');
        Route::post('{assignment}/kirim', 'submit')->whereNumber('assignment')->name('submit');
        Route::delete('{assignment}/kirim', 'reopen')->whereNumber('assignment')->name('reopen');
        Route::post('{assignment}/impor-rdm', 'rdmImport')->whereNumber('assignment')->middleware('throttle:20,1')->name('rdm.import');
        Route::get('{assignment}/ekspor-rdm', 'exportRdm')->whereNumber('assignment')->name('export-rdm');
    });

// Guru: Rapor › Remedial (ADR-051 / T-2103).
Route::middleware(['permission:'.Permission::GradesInput->value.'|'.Permission::GradesManage->value, 'feature:'.Feature::ReportCards->value])
    ->prefix('e-learning/remedial')
    ->name('remedial.')
    ->controller(ReportRemedialController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{program}', 'show')->whereNumber('program')->name('show');
        Route::post('{program}/nilai', 'saveScores')->whereNumber('program')->name('scores');
        Route::post('peserta/{participant}/keluarkan', 'excludeParticipant')->whereNumber('participant')->name('participants.exclude');
        Route::post('peserta/{participant}/bimbingan', 'recordGuidance')->whereNumber('participant')->name('participants.guidance');
        Route::post('{program}/buat-cbt', 'createCbtExam')->whereNumber('program')->name('cbt.create');
        Route::post('{program}/tarik-cbt', 'pullCbtScores')->whereNumber('program')->name('cbt.pull');
    });

// Wali kelas: Remedial Kelas; Pemantau: Rekap Remedial (ADR-051 / T-2104).
Route::middleware(['permission:'.Permission::GradesView->value.'|'.Permission::GradesManage->value, 'feature:'.Feature::ReportCards->value])
    ->get('e-learning/rapor/remedial-kelas', [ReportRemedialReportController::class, 'classroom'])
    ->name('remedial.classroom');

Route::middleware(['permission:'.Permission::GradesMonitor->value, 'feature:'.Feature::ReportCards->value])
    ->get('e-learning/pemantauan/rekap-remedial', [ReportRemedialReportController::class, 'recap'])
    ->name('remedial.recap');

// Wali kelas, operator, kepala: Kehadiran & Catatan, Status Nilai, Cetak Rapor.
Route::middleware(['permission:'.$gradesAny, 'feature:'.Feature::ReportCards->value])
    ->prefix('e-learning/rapor')
    ->name('report-classes.')
    ->controller(ReportClassController::class)
    ->group(function (): void {
        Route::get('kehadiran', 'records')->name('records');
        Route::get('status-nilai', 'status')->name('status');
        Route::get('cetak-rapor', 'print')->name('print');
        Route::put('{classroom}/kehadiran', 'updateRecords')->whereNumber('classroom')->name('records.update');
        Route::get('{classroom}/kehadiran/template', 'recordsTemplate')->whereNumber('classroom')->name('records.template');
        Route::post('{classroom}/kehadiran/impor', 'recordsImport')->whereNumber('classroom')->middleware('throttle:10,1')->name('records.import');
        Route::post('{classroom}/catatan-massal', 'batchNote')->whereNumber('classroom')->name('records.batch-note');
        Route::post('{classroom}/kunci', 'lock')->whereNumber('classroom')->name('lock');
        Route::delete('{classroom}/kunci', 'unlock')->whereNumber('classroom')->name('unlock');
        Route::get('{classroom}/identitas', 'identity')->whereNumber('classroom')->name('identity');
        Route::get('{classroom}/pdf', 'pdf')->whereNumber('classroom')->name('pdf');
        Route::get('{classroom}/leger', 'ledger')->whereNumber('classroom')->name('ledger');
        Route::post('{classroom}/terbitkan', 'publish')->whereNumber('classroom')->middleware('throttle:6,1')->name('publish');
    });

// Operator: Nilai KKTP dan Pengaturan Cetak.
Route::middleware(['permission:'.Permission::GradesManage->value, 'feature:'.Feature::ReportCards->value])
    ->prefix('e-learning/rapor')
    ->name('report-settings.')
    ->controller(ReportSettingController::class)
    ->group(function (): void {
        Route::get('nilai-kktp', 'kktp')->name('kktp');
        Route::put('nilai-kktp', 'updateKktp')->name('kktp.update');
        Route::get('pengaturan-cetak', 'print')->name('print');
        Route::put('pengaturan-cetak', 'updatePrint')->name('print.update');
    });

// Kepala madrasah (hanya lihat): Pemantauan, Rekap Nilai, Kinerja Input Guru, unduh rekap.
Route::middleware(['permission:'.Permission::GradesMonitor->value.'|'.Permission::GradesManage->value, 'feature:'.Feature::ReportCards->value])
    ->prefix('e-learning/rapor')
    ->name('report-monitor.')
    ->controller(ReportMonitorController::class)
    ->group(function (): void {
        Route::get('pemantauan', 'dashboard')->name('dashboard');
        Route::get('rekap-nilai', 'ledger')->name('ledger');
        Route::get('kinerja-guru', 'teachers')->name('teachers');
        Route::get('unduh-rekap', 'export')->name('export');
    });
