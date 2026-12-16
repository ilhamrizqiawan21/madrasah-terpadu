<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\BillingRunController;
use App\Http\Controllers\Admin\CashierController;
use App\Http\Controllers\Admin\ExamDispensationController;
use App\Http\Controllers\Admin\ExamEligibilityController;
use App\Http\Controllers\Admin\ExamPeriodController;
use App\Http\Controllers\Admin\FeeTypeController;
use App\Http\Controllers\Admin\InvoiceAdjustmentController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\OnlinePaymentController;
use App\Http\Controllers\Admin\OpeningBalanceController;
use App\Http\Controllers\Admin\SiblingFamilyController;
use App\Http\Controllers\Admin\SppCardController;
use App\Http\Controllers\Admin\SppDataController;
use App\Http\Controllers\Admin\StudentDiscountController;
use App\Http\Controllers\Admin\TransferProofController;
use App\Http\Controllers\Billing\ReceiptController;
use Illuminate\Support\Facades\Route;

Route::prefix('keuangan')->group(function (): void {
    Route::controller(FeeTypeController::class)
        ->middleware(['permission:'.Permission::FeeTypesManage->value, 'feature:'.Feature::Billing->value])
        ->group(function (): void {
            Route::get('jenis-tagihan', 'index')->name('fee-types.index');
            Route::post('jenis-tagihan', 'store')->name('fee-types.store');
            Route::put('jenis-tagihan/{feeType}', 'update')->name('fee-types.update');
            Route::patch('jenis-tagihan/{feeType}/toggle', 'toggle')->name('fee-types.toggle');
            Route::delete('jenis-tagihan/{feeType}', 'destroy')->name('fee-types.destroy');
        });

    Route::controller(StudentDiscountController::class)
        ->middleware(['permission:'.Permission::FeeTypesManage->value, 'feature:'.Feature::Billing->value])
        ->group(function (): void {
            Route::get('diskon', 'index')->name('discounts.index');
            Route::post('diskon', 'store')->name('discounts.store');
            Route::put('diskon/{studentDiscount}', 'update')->name('discounts.update');
            Route::patch('diskon/{studentDiscount}/toggle', 'toggle')->name('discounts.toggle');
        });

    Route::controller(BillingRunController::class)
        ->middleware(['permission:'.Permission::InvoicesIssue->value, 'feature:'.Feature::Billing->value])
        ->group(function (): void {
            Route::get('terbitkan', 'create')->name('billing-runs.create');
            Route::post('terbitkan/pratinjau', 'preview')->name('billing-runs.preview');
            Route::post('terbitkan', 'store')->name('billing-runs.store');
        });

    Route::controller(OpeningBalanceController::class)
        ->middleware(['permission:'.Permission::InvoicesIssue->value, 'feature:'.Feature::Billing->value])
        ->group(function (): void {
            Route::get('saldo-awal', 'index')->name('opening-balances.index');
            Route::get('saldo-awal/template', 'template')->name('opening-balances.template');
            Route::post('saldo-awal/pratinjau', 'preview')->name('opening-balances.preview');
            Route::post('saldo-awal', 'store')->name('opening-balances.store');
        });

    // `unit.scope`: pengguna terikat unit (mis. kepala unit) hanya melihat unitnya; pengguna lintas unit tidak terdampak.
    Route::controller(InvoiceController::class)
        ->middleware(['permission:'.Permission::InvoicesView->value, 'feature:'.Feature::Billing->value, 'unit.scope'])
        ->group(function (): void {
            Route::get('tagihan', 'index')->name('invoices.index');
            Route::get('tagihan/{invoice}', 'show')->withTrashed()->name('invoices.show');
            Route::get('siswa/{student}/tagihan', 'studentCard')->name('students.invoices');
        });

    Route::controller(SppCardController::class)
        ->middleware(['permission:'.Permission::InvoicesView->value, 'feature:'.Feature::Billing->value, 'unit.scope'])
        ->group(function (): void {
            Route::get('kartu-spp', 'index')->name('spp-cards.index');
            Route::get('kartu-spp/{student}/pdf', 'pdf')->whereNumber('student')->name('spp-cards.pdf');
            Route::get('kartu-spp/rekap/pdf', 'recapPdf')->name('spp-cards.recap');
        });

    Route::controller(SiblingFamilyController::class)
        ->middleware(['permission:'.Permission::SiblingsView->value, 'feature:'.Feature::Billing->value])
        ->group(function (): void {
            Route::get('siswa-bersaudara', 'index')->name('siblings.index');
            Route::get('siswa-bersaudara/{guardian}', 'show')->whereNumber('guardian')->name('siblings.show');
        });

    Route::get('data-spp', [SppDataController::class, 'index'])
        ->middleware(['permission:'.Permission::InvoicesView->value, 'feature:'.Feature::Billing->value, 'unit.scope'])
        ->name('spp-data.index');

    Route::post('kartu-spp/bayar-massal', [SppCardController::class, 'bulkPay'])
        ->middleware(['permission:'.Permission::PaymentsReceive->value, 'feature:'.Feature::Billing->value])
        ->name('spp-cards.bulk-pay');

    Route::controller(InvoiceAdjustmentController::class)
        ->middleware(['permission:'.Permission::InvoicesAdjust->value, 'feature:'.Feature::Billing->value])
        ->group(function (): void {
            Route::post('tagihan/{invoice}/penyesuaian', 'store')->name('invoices.adjust');
            Route::post('tagihan/{invoice}/batalkan', 'cancel')->name('invoices.cancel');
            Route::delete('tagihan/{invoice}', 'destroy')->name('invoices.destroy');
            Route::post('tagihan/{invoice}/pulihkan', 'restore')->withTrashed()->name('invoices.restore');
        });

    Route::controller(CashierController::class)
        ->middleware(['permission:'.Permission::PaymentsReceive->value, 'feature:'.Feature::Billing->value])
        ->group(function (): void {
            Route::get('kasir', 'index')->name('cashier.index');
            Route::post('kasir', 'store')->name('cashier.store');
        });

    Route::post('pembayaran/{payment}/balik', [CashierController::class, 'reverse'])
        ->middleware(['permission:'.Permission::PaymentsReverse->value, 'feature:'.Feature::Billing->value])
        ->name('payments.reverse');

    Route::get('pembayaran/{payment}/kuitansi', [ReceiptController::class, 'staff'])
        ->middleware(['permission:'.Permission::InvoicesView->value.'|'.Permission::PaymentsReceive->value, 'feature:'.Feature::Billing->value, 'unit.scope'])
        ->name('payments.receipt');

    Route::controller(TransferProofController::class)
        ->middleware(['permission:'.Permission::PaymentsReconcile->value, 'feature:'.Feature::Billing->value])
        ->group(function (): void {
            Route::get('bukti-transfer', 'index')->name('transfer-proofs.index');
            Route::get('bukti-transfer/{transferProof}/berkas', 'file')->name('transfer-proofs.file');
            Route::post('bukti-transfer/{transferProof}/setujui', 'approve')->name('transfer-proofs.approve');
            Route::post('bukti-transfer/{transferProof}/tolak', 'reject')->name('transfer-proofs.reject');
        });

    Route::controller(OnlinePaymentController::class)
        ->middleware(['permission:'.Permission::PaymentsReconcile->value, 'feature:'.Feature::Midtrans->value])
        ->group(function (): void {
            Route::get('pembayaran-online', 'index')->name('online-payments.index');
            Route::post('pembayaran-online/cocokkan', 'reconcile')->middleware('throttle:6,1')->name('online-payments.reconcile');
            Route::post('pembayaran-online/{paymentOrder}/cek', 'check')->middleware('throttle:30,1')->name('online-payments.check');
            Route::post('pembayaran-online/{paymentOrder}/tinjau', 'review')->name('online-payments.review');
        });

    Route::controller(ExamPeriodController::class)
        ->middleware(['permission:'.Permission::InvoicesView->value, 'feature:'.Feature::ExamEligibility->value])
        ->group(function (): void {
            Route::get('kelayakan-ujian', 'index')->name('exam-periods.index');
        });

    Route::controller(ExamPeriodController::class)
        ->middleware(['permission:'.Permission::InvoicesIssue->value, 'feature:'.Feature::ExamEligibility->value])
        ->group(function (): void {
            Route::post('kelayakan-ujian', 'store')->name('exam-periods.store');
            Route::put('kelayakan-ujian/{examPeriod}', 'update')->name('exam-periods.update');
            Route::patch('kelayakan-ujian/{examPeriod}/aktifkan', 'activate')->name('exam-periods.activate');
            Route::patch('kelayakan-ujian/{examPeriod}/tutup', 'close')->name('exam-periods.close');
            Route::delete('kelayakan-ujian/{examPeriod}', 'destroy')->name('exam-periods.destroy');
        });

    Route::controller(ExamDispensationController::class)
        ->middleware(['feature:'.Feature::ExamEligibility->value])
        ->group(function (): void {
            Route::post('kelayakan-ujian/{examPeriod}/dispensasi', 'store')->name('exam-periods.dispensations.store');
            Route::post('kelayakan-ujian/dispensasi/{override}/cabut', 'revoke')->name('exam-periods.dispensations.revoke');
        });

    Route::controller(ExamEligibilityController::class)
        ->middleware(['feature:'.Feature::ExamEligibility->value])
        ->group(function (): void {
            Route::get('kelayakan-ujian/{examPeriod}/daftar', 'index')->name('exam-periods.eligibility.index');
            Route::get('kelayakan-ujian/{examPeriod}/ekspor-pdf', 'exportPdf')->name('exam-periods.eligibility.pdf');
            Route::get('kelayakan-ujian/{examPeriod}/ekspor-excel', 'exportExcel')->name('exam-periods.eligibility.excel');
        });
});
