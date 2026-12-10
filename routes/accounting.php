<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\Accounting\AllowanceController;
use App\Http\Controllers\Admin\Accounting\BillingReportController;
use App\Http\Controllers\Admin\Accounting\BosController;
use App\Http\Controllers\Admin\Accounting\CashAccountController;
use App\Http\Controllers\Admin\Accounting\CashBookController;
use App\Http\Controllers\Admin\Accounting\CashBoxController;
use App\Http\Controllers\Admin\Accounting\ExternalIncomeController;
use App\Http\Controllers\Admin\Accounting\FinanceReportController;
use App\Http\Controllers\Admin\Accounting\JournalController;
use App\Http\Controllers\Admin\Accounting\JpRateController;
use App\Http\Controllers\Admin\Accounting\LedgerAccountController;
use App\Http\Controllers\Admin\Accounting\LedgerReportController;
use App\Http\Controllers\Admin\Accounting\PayrollController;
use App\Http\Controllers\Admin\Accounting\TransactionDataController;
use App\Http\Controllers\Admin\Accounting\ZisController;
use Illuminate\Support\Facades\Route;

// Akuntansi & Kas (ADR-030). Dimuat dari routes/wallet.php di dalam grup /admin.
Route::prefix('akuntansi')
    ->middleware(['permission:'.Permission::CashBookManage->value, 'feature:'.Feature::CashBook->value])
    ->group(function (): void {
        Route::controller(CashAccountController::class)->group(function (): void {
            Route::get('pos-akun', 'index')->name('cash-accounts.index');
            Route::post('pos-akun', 'store')->name('cash-accounts.store');
            Route::put('pos-akun/{account}', 'update')->whereNumber('account')->name('cash-accounts.update');
            Route::delete('pos-akun/{account}', 'destroy')->whereNumber('account')->name('cash-accounts.destroy');
            Route::get('pos-akun/pdf', 'exportPdf')->name('cash-accounts.pdf');

            Route::get('alokasi-dana', 'allocations')->name('cash-allocations.index');
            Route::put('alokasi-dana/{account}', 'updateAllocation')->whereNumber('account')->name('cash-allocations.update');
        });

        Route::controller(CashBoxController::class)->group(function (): void {
            Route::get('rekening-kas', 'index')->name('cash-boxes.index');
            Route::post('rekening-kas', 'store')->name('cash-boxes.store');
            Route::put('rekening-kas/{cashBox}', 'update')->whereNumber('cashBox')->name('cash-boxes.update');
            Route::patch('rekening-kas/{cashBox}/aktif', 'toggleActive')->whereNumber('cashBox')->name('cash-boxes.toggle');
            Route::patch('rekening-kas/{cashBox}/bawaan', 'setDefault')->whereNumber('cashBox')->name('cash-boxes.default');
            Route::delete('rekening-kas/{cashBox}', 'destroy')->whereNumber('cashBox')->name('cash-boxes.destroy');
            Route::post('rekening-kas/kanal', 'saveChannel')->name('cash-boxes.channels.save');
            Route::delete('rekening-kas/kanal/{channelRule}', 'destroyChannel')->whereNumber('channelRule')->name('cash-boxes.channels.destroy');
        });

        // Pembukuan berpasangan (ADR-037).
        Route::controller(LedgerAccountController::class)->group(function (): void {
            Route::get('akun-rekening', 'index')->name('ledger-accounts.index');
            Route::post('akun-rekening', 'store')->name('ledger-accounts.store');
            Route::put('akun-rekening/{account}', 'update')->whereNumber('account')->name('ledger-accounts.update');
            Route::delete('akun-rekening/{account}', 'destroy')->whereNumber('account')->name('ledger-accounts.destroy');
        });

        Route::controller(JournalController::class)->group(function (): void {
            Route::get('jurnal', 'index')->name('journals.index');
            Route::post('jurnal', 'store')->name('journals.store');
            Route::put('jurnal/{journal}', 'update')->whereNumber('journal')->name('journals.update');
            Route::post('jurnal/{journal}/koreksi', 'reverse')->whereNumber('journal')->name('journals.reverse');
            Route::post('jurnal/{journal}/pindah-unit', 'moveUnit')->whereNumber('journal')->name('journals.move-unit');
        });

        Route::controller(CashBookController::class)->group(function (): void {
            Route::get('buku-kas', 'index')->name('cash-book.index');
            Route::post('buku-kas/pengeluaran', 'storeExpense')->name('cash-book.expense');
            Route::post('buku-kas/pindah-dana', 'transfer')->name('cash-book.transfer');
            Route::post('buku-kas/{entry}/koreksi', 'reverse')->whereNumber('entry')->name('cash-book.reverse');
            Route::get('buku-kas/pdf', 'exportPdf')->name('cash-book.pdf');
            Route::get('buku-kas/{entry}/bukti', 'voucher')->whereNumber('entry')->name('cash-book.voucher');
            Route::get('buku-kas/excel', 'exportExcel')->name('cash-book.excel');
        });

        Route::controller(BosController::class)->prefix('bos')->group(function (): void {
            Route::get('dana-masuk', 'tranches')->name('bos-tranches.index');
            Route::post('dana-masuk', 'storeTranche')->name('bos-tranches.store');
            Route::post('dana-masuk/{tranche}/batal', 'cancelTranche')->whereNumber('tranche')->name('bos-tranches.cancel');
            Route::get('dana-masuk/pdf', 'tranchesPdf')->name('bos-tranches.pdf');

            Route::get('rkas', 'rkas')->name('bos-rkas.index');
            Route::post('rkas', 'storeActivity')->name('bos-rkas.store');
            Route::put('rkas/{activity}', 'updateActivity')->whereNumber('activity')->name('bos-rkas.update');
            Route::delete('rkas/{activity}', 'destroyActivity')->whereNumber('activity')->name('bos-rkas.destroy');
            Route::get('rkas/pdf', 'rkasPdf')->name('bos-rkas.pdf');

            Route::get('bku', 'bku')->name('bos-bku.index');
            Route::post('bku', 'storeExpense')->name('bos-bku.store');
            Route::post('bku/{expense}/batal', 'cancelExpense')->whereNumber('expense')->name('bos-bku.cancel');
            Route::get('bku/pdf', 'bkuPdf')->name('bos-bku.pdf');
            Route::get('bku/excel', 'bkuExcel')->name('bos-bku.excel');
            Route::get('bku/spj-k7', 'spjPdf')->name('bos-bku.spj');
        });

        Route::controller(ZisController::class)->group(function (): void {
            Route::get('zis', 'index')->name('zis.index');
            Route::post('zis', 'store')->name('zis.store');
            Route::post('zis/{transaction}/batal', 'cancel')->whereNumber('transaction')->name('zis.cancel');
            Route::get('zis/pdf', 'exportPdf')->name('zis.pdf');
            Route::get('zis/excel', 'exportExcel')->name('zis.excel');
        });

        Route::controller(ExternalIncomeController::class)->group(function (): void {
            Route::get('pemasukan-lain', 'index')->name('external-income.index');
            Route::post('pemasukan-lain', 'store')->name('external-income.store');
            Route::get('pemasukan-lain/pdf', 'exportPdf')->name('external-income.pdf');
            Route::get('pemasukan-lain/excel', 'exportExcel')->name('external-income.excel');
        });
    });

// Laporan akuntansi hanya-baca (juga untuk Pembina Yayasan).
Route::prefix('akuntansi')
    ->middleware(['permission:'.Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature:'.Feature::CashBook->value])
    ->controller(LedgerReportController::class)
    ->group(function (): void {
        Route::get('laporan-akuntansi', 'trialBalance')->name('ledger-report.index');
        Route::get('laba-rugi', 'profitLoss')->name('profit-loss.index');
        Route::get('neraca', 'balanceSheet')->name('balance-sheet.index');
    });

Route::prefix('akuntansi')
    ->middleware(['permission:'.Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature:'.Feature::CashBook->value])
    ->controller(TransactionDataController::class)
    ->group(function (): void {
        Route::get('data-transaksi', 'index')->name('transactions.index');
        Route::get('data-transaksi/pdf', 'exportPdf')->name('transactions.pdf');
        Route::get('data-transaksi/excel', 'exportExcel')->name('transactions.excel');
    });

// Penggajian memakai izin sendiri (payroll.manage) di bawah kunci fitur yang sama.
Route::prefix('akuntansi/penggajian')
    ->middleware(['permission:'.Permission::PayrollManage->value, 'feature:'.Feature::CashBook->value])
    ->controller(PayrollController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('payroll.index');
        Route::post('/', 'store')->name('payroll.store');
        Route::post('siapkan', 'prepare')->name('payroll.prepare');
        Route::post('buat-draf', 'generate')->name('payroll.generate');
        Route::post('ambil-jp', 'refreshHours')->name('payroll.refresh-hours');
        Route::post('dasar-honor', 'setHonorBasis')->name('payroll.honor-basis');
        Route::post('ambil-tunjangan', 'refreshAllowances')->name('payroll.refresh-allowances');
        Route::post('bayar', 'pay')->name('payroll.pay');
        Route::put('{slip}', 'update')->whereNumber('slip')->name('payroll.update');
        Route::delete('{slip}', 'destroy')->whereNumber('slip')->name('payroll.destroy');
        Route::post('{slip}/batal', 'cancel')->whereNumber('slip')->name('payroll.cancel');
        Route::get('{slip}/slip', 'slipPdf')->whereNumber('slip')->name('payroll.slip');
        Route::get('rekap/pdf', 'exportPdf')->name('payroll.pdf');
        Route::get('rekap/excel', 'exportExcel')->name('payroll.excel');
    });

// Master tunjangan (ADR-073): izin yang sama dengan penggajian (bendahara dan admin).
Route::prefix('akuntansi/master-tunjangan')
    ->middleware(['permission:'.Permission::PayrollManage->value, 'feature:'.Feature::CashBook->value])
    ->controller(AllowanceController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('allowances.index');
        Route::post('jenis', 'storeType')->name('allowances.types.store');
        Route::put('jenis/{type}', 'updateType')->whereNumber('type')->name('allowances.types.update');
        Route::delete('jenis/{type}', 'destroyType')->whereNumber('type')->name('allowances.types.destroy');
        Route::put('{assignment}', 'updateAssignment')->whereNumber('assignment')->name('allowances.update');
        Route::delete('{assignment}', 'destroyAssignment')->whereNumber('assignment')->name('allowances.destroy');
        Route::post('tugaskan', 'assign')->name('allowances.assign');
        Route::post('{assignment}/akhiri', 'end')->whereNumber('assignment')->name('allowances.end');
    });

// Master tarif JP (ADR-074): izin penggajian.
Route::prefix('akuntansi/master-tarif-jp')
    ->middleware(['permission:'.Permission::PayrollManage->value, 'feature:'.Feature::CashBook->value])
    ->controller(JpRateController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('jp-rates.index');
        Route::post('/', 'store')->name('jp-rates.store');
        Route::put('{rate}', 'update')->whereNumber('rate')->name('jp-rates.update');
        Route::delete('{rate}', 'destroy')->whereNumber('rate')->name('jp-rates.destroy');
        Route::post('terapkan', 'apply')->name('jp-rates.apply');
    });

// Laporan keuangan (grup Laporan di sidebar).
Route::prefix('laporan')->controller(FinanceReportController::class)->group(function (): void {
    Route::middleware(['permission:'.Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature:'.Feature::CashBook->value])->group(function (): void {
        Route::get('kas-bos', 'bos')->name('reports.finance.bos');
        Route::get('kas-zis', 'zis')->name('reports.finance.zis');
    });
    Route::get('rekap-penggajian', 'payroll')
        ->middleware(['permission:'.Permission::PayrollManage->value, 'feature:'.Feature::CashBook->value])
        ->name('reports.finance.payroll');
});

Route::prefix('laporan')->controller(BillingReportController::class)->group(function (): void {
    Route::middleware(['permission:'.Permission::InvoicesView->value, 'feature:'.Feature::Billing->value])->group(function (): void {
        Route::get('tunggakan', 'arrears')->name('reports.finance.arrears');
        Route::get('potensi-pemasukan', 'projection')->name('reports.finance.projection');
    });
    Route::get('arus-kas', 'cashflow')
        ->middleware(['permission:'.Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature:'.Feature::CashBook->value])
        ->name('reports.finance.cashflow');
});
