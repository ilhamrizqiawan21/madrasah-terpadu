<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\AttendanceReportController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BehaviorReportController;
use App\Http\Controllers\Admin\HabitReportController;
use App\Http\Controllers\Admin\OperationalReportController;
use App\Http\Controllers\Admin\QuranReportController;
use Illuminate\Support\Facades\Route;

// Laporan absensi siswa: juga untuk wali kelas (dibatasi rombel perwaliannya di controller).
Route::prefix('laporan')
    ->name('reports.')
    ->middleware(['permission:'.Permission::ReportsView->value.'|'.Permission::AttendanceView->value, 'feature:'.Feature::Attendance->value])
    ->group(function (): void {
        Route::get('/', [AttendanceReportController::class, 'index'])->name('index');
        Route::get('presensi/pdf', [AttendanceReportController::class, 'exportPdf'])->name('attendance.pdf');
        Route::get('presensi/excel', [AttendanceReportController::class, 'exportExcel'])->name('attendance.excel');
    });

Route::prefix('laporan')
    ->name('reports.')
    ->middleware('permission:'.Permission::ReportsView->value)
    ->group(function (): void {

        Route::middleware('feature:'.Feature::Behavior->value)->group(function (): void {
            Route::get('bk', [BehaviorReportController::class, 'index'])->name('behavior.index');
            Route::get('bk/pdf', [BehaviorReportController::class, 'exportPdf'])->name('behavior.pdf');
            Route::get('bk/excel', [BehaviorReportController::class, 'exportExcel'])->name('behavior.excel');
        });

        Route::middleware('feature:'.Feature::Quran->value)->group(function (): void {
            Route::get('hafalan', [QuranReportController::class, 'index'])->name('quran.index');
            Route::get('hafalan/pdf', [QuranReportController::class, 'exportPdf'])->name('quran.pdf');
            Route::get('hafalan/excel', [QuranReportController::class, 'exportExcel'])->name('quran.excel');
        });

        Route::middleware('feature:'.Feature::Habits->value)->group(function (): void {
            Route::get('pembiasaan', [HabitReportController::class, 'index'])->name('habits.index');
            Route::get('pembiasaan/pdf', [HabitReportController::class, 'exportPdf'])->name('habits.pdf');
            Route::get('pembiasaan/excel', [HabitReportController::class, 'exportExcel'])->name('habits.excel');
        });

        Route::get('leger', [OperationalReportController::class, 'ledger'])->name('ledger.index');
        Route::get('absensi-pegawai', [OperationalReportController::class, 'staffAttendance'])->name('staff-attendance.index');
        Route::get('izin-siswa', [OperationalReportController::class, 'studentLeaves'])
            ->middleware('feature:'.Feature::Attendance->value)
            ->name('student-leaves.index');
        Route::get('asrama', [OperationalReportController::class, 'dormitory'])->name('dormitory.index');
        Route::get('perpustakaan', [OperationalReportController::class, 'library'])->name('library.index');
    });

Route::get('laporan/jejak-audit', [AuditLogController::class, 'index'])
    ->middleware('permission:'.Permission::AuditView->value)
    ->name('reports.audit.index');
