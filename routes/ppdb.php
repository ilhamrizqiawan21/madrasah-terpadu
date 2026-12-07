<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Http\Controllers\Admin\PpdbController;
use App\Http\Controllers\Admin\PpdbEntrancePaymentController;
use App\Http\Controllers\Admin\PpdbRequirementController;
use App\Http\Controllers\Admin\PpdbSelectionScheduleController;
use App\Http\Controllers\Admin\PpdbSelectionSessionController;
use Illuminate\Support\Facades\Route;

/*
| Penerimaan Siswa (PPDB): gelombang, pendaftar, seleksi + konversi jadi siswa, kasir formulir, laporan.
*/
Route::prefix('ppdb')->name('ppdb.')->controller(PpdbController::class)->group(function (): void {
    Route::post('uang-pangkal/{bill}/bayar', [PpdbEntrancePaymentController::class, 'pay'])
        ->whereNumber('bill')->middleware('permission:'.Permission::StudentsManage->value.'|'.Permission::PaymentsReceive->value)->name('entrance.pay');
    Route::post('uang-pangkal/{bill}/setujui-terlambat', [PpdbEntrancePaymentController::class, 'approveLate'])
        ->whereNumber('bill')->middleware('permission:'.Permission::StudentsManage->value)->name('entrance.approve-late');
    Route::middleware('permission:'.Permission::StudentsManage->value.'|'.Permission::PpdbView->value)->group(function (): void {
        Route::get('pengaturan', 'waves')->name('waves.index');
        Route::get('pengaturan/{wave}', 'showWave')->whereNumber('wave')->name('waves.show');
        Route::get('pendaftar', 'applicants')->name('applicants.index');
        Route::get('pendaftar/{applicant}/foto', 'photo')->whereNumber('applicant')->name('applicants.photo');
        Route::get('pendaftar/{applicant}/berkas/{document}', 'document')->whereNumber(['applicant', 'document'])->scopeBindings()->name('applicants.document');
        Route::get('dashboard', [PpdbSelectionScheduleController::class, 'dashboard'])->name('dashboard');
        Route::get('jadwal-seleksi', [PpdbSelectionScheduleController::class, 'index'])->name('schedule.index');
        Route::get('seleksi', 'selection')->name('selection.index');
    });

    Route::middleware('permission:'.Permission::StudentsManage->value)->group(function (): void {
        Route::post('pengaturan', 'storeWave')->name('waves.store');
        Route::put('pengaturan/{wave}', 'updateWave')->whereNumber('wave')->name('waves.update');
        Route::put('pengaturan/{wave}/alur', [PpdbSelectionSessionController::class, 'configureFlow'])->whereNumber('wave')->name('waves.flow.update');
        Route::put('pengaturan/{wave}/wawancara', [PpdbSelectionSessionController::class, 'configureInterview'])->whereNumber('wave')->name('waves.interview.update');
        Route::put('pengaturan/{wave}/uang-pangkal', [PpdbSelectionSessionController::class, 'configureEntranceFee'])->whereNumber('wave')->name('waves.entrance-fee.update');
        Route::post('pengaturan/{wave}/sesi', [PpdbSelectionSessionController::class, 'storeSession'])->whereNumber('wave')->name('waves.sessions.store');
        Route::put('sesi/{session}', [PpdbSelectionSessionController::class, 'updateSession'])->whereNumber('session')->name('sessions.update');
        Route::put('pengaturan/{wave}/persyaratan', [PpdbRequirementController::class, 'updateDefinitions'])->whereNumber('wave')->name('waves.requirements.update');
        Route::put('pengaturan/kontak', 'updateContact')->name('contact.update');
        Route::post('pengaturan/{wave}/umumkan', 'announceWave')->whereNumber('wave')->name('waves.announce');
        Route::post('pengaturan/{wave}/pengumuman', 'storeAnnouncement')->whereNumber('wave')->name('waves.announcements.store');
        Route::delete('pengumuman/{announcement}', 'destroyAnnouncement')->whereNumber('announcement')->name('announcements.destroy');
        Route::delete('pengaturan/{wave}', 'destroyWave')->whereNumber('wave')->name('waves.destroy');

        Route::post('pendaftar', 'storeApplicant')->name('applicants.store');
        Route::put('pendaftar/{applicant}', 'updateApplicant')->whereNumber('applicant')->name('applicants.update');
        Route::delete('pendaftar/{applicant}', 'destroyApplicant')->whereNumber('applicant')->name('applicants.destroy');
        Route::post('pendaftar/{applicant}/batalkan-tagihan', 'voidEntranceBill')->whereNumber('applicant')->name('applicants.entrance-bill.void');
        Route::post('pendaftar/{applicant}/terbitkan-ulang-tagihan', 'reissueEntranceBill')->whereNumber('applicant')->name('applicants.entrance-bill.reissue');
        Route::post('pendaftar/{applicant}/kembalikan-keputusan', 'resetApplicantDecision')->whereNumber('applicant')->name('applicants.decision.reset');
        Route::post('pendaftar/{applicant}/berkas', 'uploadApplicantDocument')->whereNumber('applicant')->name('applicants.documents.upload');
        Route::post('pendaftar/{applicant}/jawaban', [PpdbRequirementController::class, 'storeAnswers'])->whereNumber('applicant')->name('applicants.answers.store');
        Route::post('pendaftar/{applicant}/kehadiran', [PpdbSelectionSessionController::class, 'recordAttendance'])->whereNumber('applicant')->name('applicants.attendance.record');
        Route::post('pendaftar/{applicant}/tempatkan-jadwal', [PpdbSelectionSessionController::class, 'place'])->whereNumber('applicant')->name('applicants.session.place');
        Route::post('pendaftar/{applicant}/jadwalkan-ulang', [PpdbSelectionSessionController::class, 'reschedule'])->whereNumber('applicant')->name('applicants.session.reschedule');
        Route::post('berkas/{document}/verifikasi', 'reviewDocument')->whereNumber('document')->name('documents.review');
        Route::post('pendaftar/{applicant}/buat-akun', 'createAccount')->whereNumber('applicant')->name('applicants.account.create');

        Route::post('jadwal-seleksi/kehadiran', [PpdbSelectionScheduleController::class, 'recordAttendance'])->name('schedule.attendance');

        Route::put('seleksi/{applicant}', 'score')->whereNumber('applicant')->name('selection.score');
        Route::post('seleksi/keputusan-massal', 'decideMany')->name('selection.decide-many');
        Route::post('seleksi/konversi', 'convert')->name('selection.convert');
    });

    Route::middleware('permission:'.Permission::StudentsManage->value.'|'.Permission::PaymentsReceive->value.'|'.Permission::PpdbView->value)->group(function (): void {
        Route::get('kasir', 'cashier')->name('cashier.index');
        Route::get('kasir/{applicant}/kuitansi', 'receipt')->whereNumber('applicant')->name('cashier.receipt');
    });

    Route::middleware('permission:'.Permission::StudentsManage->value.'|'.Permission::PaymentsReceive->value)->group(function (): void {
        Route::post('kasir/{applicant}/bayar', 'pay')->whereNumber('applicant')->name('cashier.pay');
        Route::post('kasir/{applicant}/batal', 'cancelPayment')->whereNumber('applicant')->name('cashier.cancel');
    });

    Route::get('laporan', 'report')->middleware('permission:'.Permission::ReportsView->value)->name('report');
});
