<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Admin\AchievementController;
use App\Http\Controllers\Admin\BehaviorMonthlyRecapController;
use App\Http\Controllers\Admin\BehaviorRecordController;
use App\Http\Controllers\Admin\CleanlinessController;
use App\Http\Controllers\Admin\CounselingController;
use App\Http\Controllers\Admin\DisciplineController;
use App\Http\Controllers\Admin\LateBehaviorController;
use App\Http\Controllers\Admin\PointRuleController;
use App\Http\Controllers\Admin\RewardController;
use Illuminate\Support\Facades\Route;

Route::prefix('perilaku')
    ->name('behavior.')
    ->middleware('feature:'.Feature::Behavior->value)
    ->group(function (): void {
        Route::controller(BehaviorRecordController::class)
            ->group(function (): void {
                Route::get('/', 'index')
                    ->middleware('permission:'.Permission::BehaviorView->value)
                    ->name('index');
                Route::post('/', 'store')
                    ->middleware('permission:'.Permission::BehaviorRecord->value)
                    ->name('store');
                Route::post('{behaviorRecord}/batal', 'void')
                    ->whereNumber('behaviorRecord')
                    ->middleware('permission:'.Permission::BehaviorVoid->value)
                    ->name('void');
                Route::get('{behaviorRecord}/bukti', 'evidence')
                    ->whereNumber('behaviorRecord')
                    ->middleware('permission:'.Permission::BehaviorView->value)
                    ->name('evidence');
            });

        Route::controller(BehaviorMonthlyRecapController::class)
            ->prefix('rekap-bulanan')
            ->name('monthly-recap.')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('pdf', 'exportPdf')->name('pdf');
                Route::get('excel', 'exportExcel')->name('excel');
            });

        Route::controller(AchievementController::class)->prefix('prestasi')->name('achievements.')->group(function (): void {
            Route::get('/', 'index')->middleware('permission:'.Permission::BehaviorView->value)->name('index');
            Route::post('/', 'store')->middleware('permission:'.Permission::BehaviorRecord->value)->name('store');
            Route::delete('{achievement}', 'destroy')->whereNumber('achievement')
                ->middleware('permission:'.Permission::BehaviorRecord->value)->name('destroy');
        });

        Route::controller(CleanlinessController::class)->prefix('kebersihan-kelas')->name('cleanliness.')
            ->middleware('permission:'.Permission::BehaviorRecord->value)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::post('{classroom}/poin', 'award')->whereNumber('classroom')->name('award');
            });

        Route::get('keterlambatan', [LateBehaviorController::class, 'index'])
            ->middleware('permission:'.Permission::BehaviorRecord->value)
            ->name('late.index');

        Route::prefix('aturan')
            ->name('rules.')
            ->middleware('permission:'.Permission::PointRulesManage->value)
            ->controller(PointRuleController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('{pointRule}', 'update')->whereNumber('pointRule')->name('update');
                Route::patch('{pointRule}/status', 'toggle')->whereNumber('pointRule')->name('toggle');
                Route::delete('{pointRule}', 'destroy')->whereNumber('pointRule')->name('destroy');
                Route::post('impor', 'import')->name('import');
                Route::get('templat', 'template')->name('template');
            });

        Route::controller(DisciplineController::class)
            ->group(function (): void {
                Route::get('tindak-lanjut', 'index')
                    ->middleware('permission:'.Permission::BehaviorView->value)
                    ->name('discipline.index');
                Route::post('tindak-lanjut/{followup}/selesai', 'completeFollowup')
                    ->whereNumber('followup')
                    ->name('followups.done');
                Route::post('ambang', 'storeThreshold')
                    ->middleware('permission:'.Permission::ThresholdsManage->value)
                    ->name('thresholds.store');
                Route::put('ambang/{threshold}', 'updateThreshold')
                    ->whereNumber('threshold')
                    ->middleware('permission:'.Permission::ThresholdsManage->value)
                    ->name('thresholds.update');
                Route::patch('ambang/{threshold}/status', 'toggleThreshold')
                    ->whereNumber('threshold')
                    ->middleware('permission:'.Permission::ThresholdsManage->value)
                    ->name('thresholds.toggle');
                Route::delete('ambang/{threshold}', 'destroyThreshold')
                    ->whereNumber('threshold')
                    ->middleware('permission:'.Permission::ThresholdsManage->value)
                    ->name('thresholds.destroy');
            });

        Route::prefix('reward')
            ->name('rewards.')
            ->middleware('feature:'.Feature::Rewards->value)
            ->controller(RewardController::class)
            ->group(function (): void {
                Route::get('/', 'index')
                    ->middleware('permission:'.Permission::BehaviorView->value)
                    ->name('index');
                Route::post('penawaran', 'storeOffer')
                    ->middleware('permission:'.Permission::RewardsApprove->value)
                    ->name('offers.store');
                Route::put('penawaran/{rewardOffer}', 'updateOffer')
                    ->whereNumber('rewardOffer')
                    ->middleware('permission:'.Permission::RewardsApprove->value)
                    ->name('offers.update');
                Route::patch('penawaran/{rewardOffer}/status', 'toggleOffer')
                    ->whereNumber('rewardOffer')
                    ->middleware('permission:'.Permission::RewardsApprove->value)
                    ->name('offers.toggle');
                Route::delete('penawaran/{rewardOffer}', 'destroyOffer')
                    ->whereNumber('rewardOffer')
                    ->middleware('permission:'.Permission::RewardsApprove->value)
                    ->name('offers.destroy');
                Route::post('penukaran', 'requestRedemption')
                    ->name('redemptions.store');
                Route::post('penukaran/{rewardRedemption}/setujui', 'approve')
                    ->whereNumber('rewardRedemption')
                    ->middleware('permission:'.Permission::RewardsApprove->value)
                    ->name('redemptions.approve');
                Route::post('penukaran/{rewardRedemption}/tolak', 'reject')
                    ->whereNumber('rewardRedemption')
                    ->middleware('permission:'.Permission::RewardsApprove->value)
                    ->name('redemptions.reject');
            });
    });

// Catatan konseling & surat panggilan orang tua (rahasia: BK mengelola, kepala unit melihat).
Route::prefix('kesiswaan/konseling')
    ->name('counseling.')
    ->middleware('feature:'.Feature::Behavior->value)
    ->controller(CounselingController::class)
    ->group(function (): void {
        // Wali kelas juga boleh melihat (siswa rombel perwaliannya) — dicek di controller.
        Route::middleware('permission:'.Permission::CounselingManage->value.'|'.Permission::CounselingView->value.'|'.Permission::CbtTeach->value)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('surat/{summons}', 'summonsPdf')->whereNumber('summons')->name('summons.pdf');
        });
        Route::middleware('permission:'.Permission::CounselingManage->value)->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::put('{session}', 'update')->whereNumber('session')->name('update');
            Route::delete('{session}', 'destroy')->whereNumber('session')->name('destroy');
            Route::post('{session}/pulihkan', 'restore')->whereNumber('session')->name('restore');
            Route::post('surat', 'storeSummons')->name('summons.store');
        });
    });
