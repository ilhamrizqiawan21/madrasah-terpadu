<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Billing\ReceiptController;
use App\Http\Controllers\Guardian\AccountController;
use App\Http\Controllers\Guardian\AgendaController;
use App\Http\Controllers\Guardian\AssignmentController;
use App\Http\Controllers\Guardian\AttendanceController;
use App\Http\Controllers\Guardian\BehaviorController;
use App\Http\Controllers\Guardian\BillingController;
use App\Http\Controllers\Guardian\CharacterController;
use App\Http\Controllers\Guardian\ChildCardController;
use App\Http\Controllers\Guardian\ChildContextController;
use App\Http\Controllers\Guardian\ChildInformationController;
use App\Http\Controllers\Guardian\ComplaintController;
use App\Http\Controllers\Guardian\ExamResultController;
use App\Http\Controllers\Guardian\HabitController;
use App\Http\Controllers\Guardian\HistoryController;
use App\Http\Controllers\Guardian\HomeController;
use App\Http\Controllers\Guardian\LeaveRequestController;
use App\Http\Controllers\Guardian\MemorizationController;
use App\Http\Controllers\Guardian\NotificationInboxController;
use App\Http\Controllers\Guardian\NotificationPreferenceController;
use App\Http\Controllers\Guardian\PaymentController;
use App\Http\Controllers\Guardian\PpdbController as GuardianPpdbController;
use App\Http\Controllers\Guardian\ReportCardController;
use App\Http\Controllers\Guardian\ScheduleController;
use App\Http\Controllers\Guardian\ServicesController;
use App\Http\Controllers\Guardian\SummonsController;
use App\Http\Controllers\Guardian\TransferProofController;
use App\Http\Controllers\Guardian\WalletController;
use App\Services\Guardian\ChildInformation;
use Illuminate\Support\Facades\Route;

/*
| Portal wali murid (T-301+). Dimuat di dalam grup /wali pada routes/web.php.
*/
Route::get('/', HomeController::class)->name('home');
Route::prefix('ppdb')->name('ppdb.')->controller(GuardianPpdbController::class)->group(function (): void {
    Route::post('{applicant}/berkas', 'uploadDocument')->whereNumber('applicant')->name('documents.upload');
    Route::post('{applicant}/jawaban', 'storeAnswers')->whereNumber('applicant')->name('answers.store');
    Route::get('{applicant}/persyaratan', 'requirements')->whereNumber('applicant')->name('requirements');
    Route::get('berkas/{document}', 'downloadDocument')->whereNumber('document')->name('documents.download');
    Route::post('{applicant}/sesi', 'bookSession')->whereNumber('applicant')->middleware('throttle:20,1')->name('session.book');
    Route::post('{applicant}/bayar', 'pay')->whereNumber('applicant')->middleware('throttle:10,1')->name('pay');
    Route::post('{applicant}/uang-pangkal/bayar', 'payEntranceFee')->whereNumber('applicant')->middleware('throttle:10,1')->name('entrance.pay');
    Route::get('bayar/{paymentOrder:order_id}', 'showPayment')->name('payment.show');
    Route::get('bayar/{paymentOrder:order_id}/selesai', 'finishPayment')->name('payment.finish');
});
Route::post('anak', ChildContextController::class)->name('child.update');
Route::get('riwayat', HistoryController::class)->name('history');
Route::get('akun', AccountController::class)->name('account');
Route::get('agenda', AgendaController::class)->name('agenda');
Route::get('pengaduan', [ComplaintController::class, 'index'])->name('complaints.index');
Route::post('pengaduan', [ComplaintController::class, 'store'])->middleware('throttle:5,1')->name('complaints.store');
Route::put('akun/notifikasi', [NotificationPreferenceController::class, 'update'])->name('notifications.preferences.update');

Route::prefix('notifikasi')
    ->name('notifications.')
    ->controller(NotificationInboxController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('baca-semua', 'markAllRead')->name('read-all');
        Route::patch('{notification}/baca', 'markRead')->name('read');
    });

Route::get('tagihan', BillingController::class)
    ->middleware('feature:'.Feature::Billing->value)
    ->name('billing');

// Pembayaran online Midtrans (T-702). URL `selesai` juga dipakai sebagai callback finish Snap.
Route::prefix('pembayaran/{paymentOrder}')
    ->middleware('feature:'.Feature::Midtrans->value)
    ->controller(PaymentController::class)
    ->group(function (): void {
        Route::get('/', 'show')->name('payments.show');
        Route::get('selesai', 'finish')->name('payments.finish');
    });

Route::prefix('anak/{student}')
    ->whereNumber('student')
    ->middleware('guardian.owns-student')
    ->group(function (): void {
        Route::get('foto', [StudentController::class, 'photo'])->name('students.photo');

        foreach (ChildInformation::MENUS as $key => [, $path, $feature]) {
            Route::get($path, ChildInformationController::class)
                ->middleware('feature:'.$feature->value)->name('students.'.$key);
        }

        Route::get('profil/kartu', ChildCardController::class)
            ->middleware('feature:'.Feature::GuardianProfile->value)->name('students.profile.card');

        Route::middleware('feature:'.Feature::Attendance->value)->group(function (): void {
            Route::get('presensi', [AttendanceController::class, 'index'])->name('students.attendance.index');
            Route::get('izin', [LeaveRequestController::class, 'create'])->name('students.leave.create');
            Route::post('izin', [LeaveRequestController::class, 'store'])
                ->middleware('throttle:10,1')
                ->name('students.leave.store');
            Route::get('izin/{leaveRequest}/lampiran', [LeaveRequestController::class, 'attachment'])
                ->whereNumber('leaveRequest')
                ->name('students.leave.attachment');
        });

        Route::middleware('feature:'.Feature::Billing->value)->group(function (): void {
            Route::get('pembayaran/{payment}/kuitansi', [ReceiptController::class, 'guardian'])
                ->whereNumber('payment')
                ->name('students.payments.receipt');
            Route::post('tagihan/{invoice}/bukti-transfer', [TransferProofController::class, 'store'])
                ->whereNumber('invoice')
                ->middleware('throttle:10,1')
                ->name('students.invoices.transfer-proof.store');
            Route::get('bukti-transfer/{transferProof}/berkas', [TransferProofController::class, 'file'])
                ->whereNumber('transferProof')
                ->name('students.transfer-proofs.file');
            Route::post('pembayaran', [PaymentController::class, 'store'])
                ->middleware(['feature:'.Feature::Midtrans->value, 'throttle:10,1'])
                ->name('students.payments.store');
        });

        Route::middleware('feature:'.Feature::Cbt->value)->group(function (): void {
            Route::get('ujian', ExamResultController::class)->name('students.exams.index');
        });

        Route::middleware('feature:'.Feature::Behavior->value)->group(function (): void {
            Route::get('perilaku', [BehaviorController::class, 'index'])->name('students.behavior.index');
            Route::get('perilaku/{behaviorRecord}/bukti', [BehaviorController::class, 'evidence'])
                ->whereNumber('behaviorRecord')
                ->name('students.behavior.evidence');
            Route::post('perilaku/tukar', [BehaviorController::class, 'requestRedemption'])
                ->middleware('feature:'.Feature::Rewards->value)
                ->name('students.behavior.redeem');
        });

        Route::middleware('feature:'.Feature::Habits->value)->group(function (): void {
            Route::get('pembiasaan', [HabitController::class, 'index'])->name('students.habits.index');
            Route::post('pembiasaan/centang', [HabitController::class, 'toggle'])->name('students.habits.toggle');
        });

        Route::middleware('feature:'.Feature::Wallet->value)->group(function (): void {
            Route::get('dompet', [WalletController::class, 'index'])->name('students.wallet.index');
            Route::patch('dompet/limit', [WalletController::class, 'updateLimit'])->name('students.wallet.limit');
            Route::patch('dompet/beku', [WalletController::class, 'toggleFreeze'])->name('students.wallet.freeze');
            Route::post('dompet/isi-saldo', [PaymentController::class, 'topUp'])
                ->middleware(['feature:'.Feature::Midtrans->value, 'throttle:10,1'])
                ->name('students.wallet.topup');
        });

        Route::middleware('feature:'.Feature::Attitude->value)->group(function (): void {
            Route::get('karakter', [CharacterController::class, 'index'])->name('students.character.index');
            Route::get('karakter/{review}/pdf', [CharacterController::class, 'pdf'])
                ->whereNumber('review')
                ->name('students.character.pdf');
        });

        Route::middleware('feature:'.Feature::Assignments->value)->group(function (): void {
            Route::get('tugas', [AssignmentController::class, 'index'])->name('students.assignments.index');
            Route::get('tugas/{assignment}/lampiran', [AssignmentController::class, 'attachment'])
                ->whereNumber('assignment')
                ->name('students.assignments.attachment');
            Route::post('tugas/{assignment}/kumpulkan', [AssignmentController::class, 'submit'])
                ->whereNumber('assignment')
                ->middleware('throttle:20,1')
                ->name('students.assignments.submit');
        });

        Route::middleware('feature:'.Feature::ReportCards->value)->group(function (): void {
            Route::get('rapor', [ReportCardController::class, 'index'])->name('students.report-cards.index');
            Route::get('rapor/{reportCard}/unduh', [ReportCardController::class, 'download'])
                ->whereNumber('reportCard')
                ->middleware('signed')
                ->name('students.report-cards.download');
        });

        Route::get('layanan', ServicesController::class)->name('students.services.index');
        Route::get('surat-panggilan', [SummonsController::class, 'index'])->name('students.summons.index');
        Route::get('surat-panggilan/{summons}', [SummonsController::class, 'pdf'])
            ->whereNumber('summons')
            ->name('students.summons.pdf');

        Route::get('jadwal', ScheduleController::class)
            ->middleware('feature:'.Feature::LessonSchedule->value)
            ->name('students.schedule.index');

        Route::middleware('feature:'.Feature::Quran->value)->group(function (): void {
            Route::get('hafalan', MemorizationController::class)->name('students.quran.index');
        });
    });
