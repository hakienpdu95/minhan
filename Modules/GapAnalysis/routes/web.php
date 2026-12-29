<?php

use Illuminate\Support\Facades\Route;
use Modules\GapAnalysis\Http\Controllers\DevelopmentPlanController;
use Modules\GapAnalysis\Http\Controllers\GapAnalysisController;

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('gap-analyses', [GapAnalysisController::class, 'index'])->name('gap-analyses.index');
    Route::post('gap-analyses/run', [GapAnalysisController::class, 'run'])->name('gap-analyses.run');
    Route::get('gap-analyses/{gap_analysis}', [GapAnalysisController::class, 'show'])->name('gap-analyses.show');

    // Kế hoạch học tập, xem docs/phan-he-ke-hoach-hoc-tap-v1.md.
    Route::controller(DevelopmentPlanController::class)->name('development-plans.')->group(function () {
        Route::post('gap-analyses/{gap_analysis}/development-plans', 'store')->name('store');
        Route::get('development-plans', 'index')->name('index');
        Route::get('development-plans/{development_plan}', 'show')->name('show');
        Route::post('development-plans/{development_plan}/approve', 'approve')->name('approve');
        Route::post('development-plans/{development_plan}/reopen', 'reopen')->name('reopen');
        Route::post('development-plans/{development_plan}/complete', 'complete')->name('complete');
        Route::post('development-plans/{development_plan}/cancel', 'cancel')->name('cancel');
        Route::put('development-plan-goals/{goal}', 'retarget')->name('goals.update');
        Route::delete('development-plan-goals/{goal}', 'removeGoal')->name('goals.destroy');
        Route::post('development-plan-goals/{goal}/activities', 'addActivity')->name('activities.store');
        Route::put('development-activities/{activity}', 'move')->name('activities.update');
        Route::delete('development-activities/{activity}', 'removeActivity')->name('activities.destroy');
    });
});
