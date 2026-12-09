<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\AcademicMasterController;
use App\Http\Controllers\Admin\ExtracurricularController;
use App\Http\Controllers\Admin\FacilityController;
use App\Http\Controllers\Admin\GraduationController;
use App\Http\Controllers\Admin\LearningObjectiveController;
use App\Http\Controllers\Admin\LessonScheduleController;
use App\Http\Controllers\Admin\RoomBookingController;
use App\Http\Controllers\Admin\TeacherAvailabilityController;
use App\Http\Controllers\Admin\TeachingLoadController;
use App\Http\Controllers\Admin\TeachingModuleController;
use App\Http\Controllers\Admin\TeachingSessionController;
use Illuminate\Support\Facades\Route;

/*
| Master Akademik hasil duplikasi alur aplikasi lama. Dimuat di dalam grup /admin pada routes/web.php.
*/
Route::middleware('permission:'.Permission::ClassroomsManage->value)
    ->prefix('akademik')
    ->controller(FacilityController::class)
    ->group(function (): void {
        Route::get('gedung', 'buildings')->name('buildings.index');
        Route::post('gedung', 'storeBuilding')->name('buildings.store');
        Route::put('gedung/{building}', 'updateBuilding')->whereNumber('building')->name('buildings.update');
        Route::delete('gedung/{building}', 'destroyBuilding')->whereNumber('building')->name('buildings.destroy');

        Route::get('ruangan', 'rooms')->name('rooms.index');
        Route::post('ruangan', 'storeRoom')->name('rooms.store');
        Route::put('ruangan/{room}', 'updateRoom')->whereNumber('room')->name('rooms.update');
        Route::delete('ruangan/{room}', 'destroyRoom')->whereNumber('room')->name('rooms.destroy');
    });

// Tingkat Kelas, Rombel (nama kelompok), Jurusan: satu halaman generik.
Route::middleware('permission:'.Permission::ClassroomsManage->value)
    ->prefix('akademik/master/{kind}')
    ->where(['kind' => 'tingkat|rombel|jurusan'])
    ->name('academic-masters.')
    ->controller(AcademicMasterController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

// Jadwal mengajar guru sendiri (lihat saja).
Route::middleware(['permission:'.Permission::CbtTeach->value, 'feature:'.Feature::LessonSchedule->value])
    ->get('akademik/jadwal-saya', [LessonScheduleController::class, 'mine'])
    ->name('lesson-schedules.mine');

// Jam Pelajaran & Jadwal Pelajaran Mingguan (kunci fitur lesson_schedule).
Route::middleware(['permission:'.Permission::ClassroomsManage->value, 'feature:'.Feature::LessonSchedule->value])
    ->prefix('akademik')
    ->controller(LessonScheduleController::class)
    ->group(function (): void {
        Route::get('jam-pelajaran', 'periods')->name('lesson-periods.index');
        Route::post('jam-pelajaran', 'storePeriod')->name('lesson-periods.store');
        Route::put('jam-pelajaran/{period}', 'updatePeriod')->whereNumber('period')->name('lesson-periods.update');
        Route::delete('jam-pelajaran/{period}', 'destroyPeriod')->whereNumber('period')->name('lesson-periods.destroy');
        Route::post('jam-pelajaran/preset', 'applyPreset')->name('lesson-periods.preset');

        Route::get('jadwal', 'schedule')->name('lesson-schedules.index');
        Route::get('jadwal/matriks', 'matrix')->name('lesson-schedules.matrix');
        Route::get('jadwal/induk', 'master')->name('lesson-schedules.master');
        Route::post('jadwal', 'plot')->name('lesson-schedules.plot');
        Route::post('jadwal/kosongkan', 'clear')->name('lesson-schedules.clear');
    });

// Ketersediaan guru (U-16 / T-1702).
Route::middleware(['permission:'.Permission::ClassroomsManage->value, 'feature:'.Feature::LessonSchedule->value])
    ->prefix('akademik/ketersediaan-guru')
    ->controller(TeacherAvailabilityController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('teacher-availability.index');
        Route::put('/', 'update')->name('teacher-availability.update');
    });

// Ekstrakurikuler, Anggota & Nilai Ekskul.
Route::middleware('permission:'.Permission::ClassroomsManage->value)
    ->prefix('akademik/ekskul')
    ->controller(ExtracurricularController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('extracurriculars.index');
        Route::post('/', 'store')->name('extracurriculars.store');
        Route::put('{extracurricular}', 'update')->whereNumber('extracurricular')->name('extracurriculars.update');
        Route::delete('{extracurricular}', 'destroy')->whereNumber('extracurricular')->name('extracurriculars.destroy');
    });

// Anggota, presensi & nilai ekskul. Guru: hanya ekskul yang ia bina (dicek di controller).
Route::middleware('permission:'.Permission::ClassroomsManage->value.'|'.Permission::CbtTeach->value)
    ->prefix('akademik/ekskul')
    ->controller(ExtracurricularController::class)
    ->group(function (): void {
        Route::get('anggota', 'members')->name('extracurriculars.members');
        Route::post('{extracurricular}/anggota', 'enroll')->whereNumber('extracurricular')->name('extracurriculars.enroll');
        Route::post('{extracurricular}/presensi', 'attendance')->whereNumber('extracurricular')->name('extracurriculars.attendance');
        Route::patch('anggota/{member}/predikat', 'grade')->whereNumber('member')->name('extracurriculars.grade');
        Route::delete('anggota/{member}', 'removeMember')->whereNumber('member')->name('extracurriculars.remove-member');
    });

// Tujuan Pembelajaran (TP) per mapel dan tingkat kelas. Guru: hanya mapel yang ia ampu (dicek di controller).
Route::middleware('permission:'.Permission::ClassroomsManage->value.'|'.Permission::CbtTeach->value)
    ->prefix('akademik/tujuan-pembelajaran')
    ->controller(LearningObjectiveController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('learning-objectives.index');
        Route::post('/', 'store')->name('learning-objectives.store');
        Route::put('{objective}', 'update')->whereNumber('objective')->name('learning-objectives.update');
        Route::delete('{objective}', 'destroy')->whereNumber('objective')->name('learning-objectives.destroy');
    });

// Kelulusan & SKL. Kepala unit meninjau (hanya lihat); penetapan oleh pengelola data siswa.
Route::prefix('akademik/kelulusan')
    ->controller(GraduationController::class)
    ->group(function (): void {
        Route::middleware('permission:'.Permission::StudentsManage->value.'|'.Permission::StudentsReview->value)->group(function (): void {
            Route::get('/', 'index')->name('graduations.index');
            Route::get('{student}/skl', 'letter')->whereNumber('student')->name('graduations.letter');
        });
        Route::put('{student}', 'decide')->middleware('permission:'.Permission::StudentsManage->value)->whereNumber('student')->name('graduations.decide');
    });

// Supervisi Modul Ajar (RPP): guru mengunggah, kepala unit meninjau.
Route::prefix('akademik/supervisi-modul')
    ->controller(TeachingModuleController::class)
    ->group(function (): void {
        Route::middleware('permission:'.Permission::TeachingModulesUpload->value.'|'.Permission::TeachingModulesReview->value)->group(function (): void {
            Route::get('/', 'index')->name('teaching-modules.index');
            Route::get('{module}/berkas', 'download')->whereNumber('module')->name('teaching-modules.download');
            Route::delete('{module}', 'destroy')->whereNumber('module')->name('teaching-modules.destroy');
        });
        Route::middleware('permission:'.Permission::TeachingModulesUpload->value)->group(function (): void {
            Route::post('/', 'store')->name('teaching-modules.store');
            Route::post('{module}/revisi', 'resubmit')->whereNumber('module')->name('teaching-modules.resubmit');
        });
        Route::put('{module}/supervisi', 'review')->whereNumber('module')
            ->middleware('permission:'.Permission::TeachingModulesReview->value)->name('teaching-modules.review');
    });

// Peminjaman Ruangan & Lab.
Route::middleware('permission:'.Permission::RoomsBook->value)
    ->prefix('akademik/pinjam-ruangan')
    ->controller(RoomBookingController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('room-bookings.index');
        Route::post('/', 'store')->name('room-bookings.store');
        Route::delete('{booking}', 'destroy')->whereNumber('booking')->name('room-bookings.destroy');
    });

// Presensi guru per JP, guru pengganti, lepas/ambil JP (ADR-074).
Route::prefix('akademik/presensi-guru-jp')
    ->middleware(['permission:'.Permission::TeachingSessionsManage->value])
    ->controller(TeachingSessionController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('teaching-sessions.index');
        Route::post('catat', 'record')->name('teaching-sessions.record');
        Route::post('pengganti', 'substitute')->name('teaching-sessions.substitute');
        Route::post('tandai-semua', 'markAll')->name('teaching-sessions.mark-all');
        Route::delete('{session}', 'clear')->whereNumber('session')->name('teaching-sessions.clear');
    });

Route::prefix('akademik/jp-pengganti')
    ->middleware(['permission:'.Permission::TeachingSessionsClaim->value])
    ->controller(TeachingSessionController::class)
    ->group(function (): void {
        Route::get('/', 'mine')->name('teaching-sessions.mine');
        Route::post('lepas', 'release')->name('teaching-sessions.release');
        Route::post('{session}/ambil', 'claim')->whereNumber('session')->name('teaching-sessions.claim');
        Route::delete('{session}', 'withdraw')->whereNumber('session')->name('teaching-sessions.withdraw');
    });

// Beban mengajar guru (mapel, kelas, JP/minggu): untuk pengelola jadwal dan bendahara penggajian.
Route::middleware(['permission:'.Permission::ClassroomsManage->value.'|'.Permission::PayrollManage->value])
    ->prefix('akademik/beban-mengajar')
    ->controller(TeachingLoadController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('teaching-loads.index');
        Route::get('excel', 'export')->name('teaching-loads.export');
    });
