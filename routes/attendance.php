<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\AttendanceCardController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\AttendanceHoursController;
use App\Http\Controllers\Admin\BiometricLogController;
use App\Http\Controllers\Admin\GuestBookController;
use App\Http\Controllers\Admin\LeaveRequestController;
use App\Http\Controllers\Admin\SchoolCalendarController;
use App\Http\Controllers\Admin\StaffAttendancePenaltyController;
use App\Http\Controllers\Admin\StaffCardController;
use App\Http\Controllers\Admin\SubjectAttendanceController;
use Illuminate\Support\Facades\Route;

/*
| Modul Presensi staf & kalender sekolah (T-505+).
| Dimuat di dalam grup /admin pada routes/web.php.
*/
Route::prefix('presensi')
    ->name('attendance.')
    ->middleware('feature:'.Feature::Attendance->value)
    ->group(function (): void {
        Route::get('/', [AttendanceController::class, 'index'])
            ->middleware('permission:'.Permission::AttendanceView->value)
            ->name('index');
        Route::post('koreksi', [AttendanceController::class, 'correct'])
            ->middleware('permission:'.Permission::AttendanceManage->value)
            ->name('correct');

        Route::prefix('izin')
            ->name('leaves.')
            ->controller(LeaveRequestController::class)
            ->group(function (): void {
                Route::get('/', 'index')
                    ->middleware('permission:'.Permission::AttendanceView->value)
                    ->name('index');
                Route::get('{leaveRequest}/lampiran', 'attachment')
                    ->whereNumber('leaveRequest')
                    ->middleware('permission:'.Permission::AttendanceView->value)
                    ->name('attachment');
                Route::post('{leaveRequest}/putuskan', 'decide')
                    ->whereNumber('leaveRequest')
                    ->middleware('permission:'.Permission::AttendanceManage->value)
                    ->name('decide');
            });

        Route::prefix('kalender')
            ->name('calendar.')
            ->controller(SchoolCalendarController::class)
            ->group(function (): void {
                Route::get('/', 'index')
                    ->middleware('permission:'.Permission::AttendanceView->value)
                    ->name('index');

                Route::middleware('permission:'.Permission::CalendarManage->value)->group(function (): void {
                    Route::post('/', 'store')->name('store');
                    Route::put('akhir-pekan', 'updateWeekend')->name('weekend.update');
                    Route::delete('{holiday}', 'destroy')->whereNumber('holiday')->name('destroy');
                });
            });
    });

Route::prefix('absensi/buku-tamu')
    ->name('guest-book.')
    ->middleware('permission:'.Permission::FrontDeskManage->value)
    ->controller(GuestBookController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('{guestBookEntry}', 'update')->whereNumber('guestBookEntry')->name('update');
        Route::get('{guestBookEntry}/foto', 'photo')->whereNumber('guestBookEntry')->name('photo');
        Route::post('{guestBookEntry}/keluar', 'checkout')->whereNumber('guestBookEntry')->name('checkout');
        Route::delete('{guestBookEntry}', 'destroy')->whereNumber('guestBookEntry')->name('destroy');
    });

Route::prefix('absensi/per-mapel')
    ->name('subject-attendance.')
    ->controller(SubjectAttendanceController::class)
    ->group(function (): void {
        Route::get('/', 'index')
            ->middleware('permission:'.Permission::AttendanceView->value)
            ->name('index');
        Route::post('/', 'store')
            ->middleware('permission:'.Permission::AttendanceManage->value)
            ->name('store');
    });

Route::prefix('absensi/denda-potongan')
    ->name('staff-penalties.')
    ->middleware('permission:'.Permission::UsersManage->value)
    ->controller(StaffAttendancePenaltyController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('{penalty}', 'update')->whereNumber('penalty')->name('update');
        Route::delete('{penalty}', 'destroy')->whereNumber('penalty')->name('destroy');
    });

Route::prefix('absensi/log-biometrik')
    ->name('biometric-logs.')
    ->middleware('permission:'.Permission::FrontDeskManage->value)
    ->controller(BiometricLogController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::patch('{biometricLog}/status', 'updateStatus')->whereNumber('biometricLog')->name('status');
        Route::delete('{biometricLog}', 'destroy')->whereNumber('biometricLog')->name('destroy');
    });

Route::prefix('absensi/jam-absensi')
    ->name('attendance-hours.')
    ->middleware('permission:'.Permission::UnitsManage->value)
    ->controller(AttendanceHoursController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::put('{unit}', 'update')->whereNumber('unit')->name('update');
    });

Route::middleware('permission:'.Permission::StudentsManage->value)
    ->controller(AttendanceCardController::class)
    ->group(function (): void {
        Route::get('absensi/kartu-rfid', 'rfid')->name('rfid-cards.index');
        Route::get('absensi/cetak-kartu', 'print')->name('student-cards.index');
    });

Route::prefix('absensi/kartu-pegawai')
    ->name('staff-cards.')
    ->middleware([
        'permission:'.Permission::UsersManage->value,
        'feature:'.Feature::StaffAttendance->value,
    ])
    ->controller(StaffCardController::class)
    ->group(function (): void {
        Route::middleware('unit.scope')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('cetak', 'printBulk')->name('print-bulk');
        });
        Route::post('{staffUser}/rfid', 'registerRfid')->whereNumber('staffUser')->name('rfid.register');
        Route::delete('{staffUser}/rfid', 'destroyRfid')->whereNumber('staffUser')->name('rfid.destroy');
        Route::delete('{staffUser}', 'revoke')->whereNumber('staffUser')->name('revoke');
        Route::post('{staffUser}/cetak', 'printSingle')->whereNumber('staffUser')->name('print');
    });
