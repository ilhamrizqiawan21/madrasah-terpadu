<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Http\Controllers\Student\AssignmentController;
use App\Http\Controllers\Student\AttendanceController;
use App\Http\Controllers\Student\HomeController;
use App\Http\Controllers\Student\MemorizationController;
use App\Http\Controllers\Student\PointController;
use App\Http\Controllers\Student\PpdbPortalController;
use App\Http\Controllers\Student\ScheduleController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::post('sapaan/tutup', [HomeController::class, 'dismissWelcome'])->name('welcome.dismiss');
Route::get('poin', PointController::class)->middleware('feature:'.Feature::Behavior->value)->name('points');
Route::get('jadwal', ScheduleController::class)->middleware('feature:'.Feature::LessonSchedule->value)->name('schedule');
Route::get('presensi', AttendanceController::class)->middleware('feature:'.Feature::Attendance->value)->name('attendance');
Route::get('hafalan', MemorizationController::class)->middleware('feature:'.Feature::Quran->value)->name('memorization');

Route::controller(AssignmentController::class)->group(function (): void {
    Route::get('tugas', 'index')->name('assignments.index');
    Route::get('tugas/{assignment}/lampiran', 'attachment')->whereNumber('assignment')->name('assignments.attachment');
    Route::post('tugas/{assignment}/kumpul', 'submit')->whereNumber('assignment')->middleware('throttle:20,1')->name('assignments.submit');
});

Route::controller(PpdbPortalController::class)->name('portal.')->group(function (): void {
    Route::post('sesi', 'bookSession')->name('session.book');
    Route::get('berkas', 'documents')->name('documents');
    Route::post('berkas', 'uploadDocument')->name('documents.upload');
    Route::post('berkas/jawaban', 'storeAnswers')->name('requirements.answers');
    Route::get('berkas/{document}/unduh', 'downloadDocument')->whereNumber('document')->name('documents.download');

    Route::get('tagihan', 'billing')->name('billing');
    Route::post('tagihan/bayar', 'payFormFee')->middleware('throttle:10,1')->name('billing.pay');
    Route::post('tagihan/uang-pangkal/bayar', 'payEntranceFee')->middleware('throttle:10,1')->name('entrance.pay');
    Route::get('tagihan/bayar/{paymentOrder:order_id}', 'showPayment')->name('payment.show');
    Route::get('tagihan/bayar/{paymentOrder:order_id}/selesai', 'finishPayment')->name('payment.finish');

    Route::get('pengumuman', 'announcements')->name('announcements');
    Route::post('pengumuman/daftar-ulang', 'confirmReregistration')->name('reregister');
    Route::get('pengumuman/surat-penerimaan', 'acceptanceLetter')->name('acceptance-letter');
    Route::get('akun', 'account')->name('account');
});
