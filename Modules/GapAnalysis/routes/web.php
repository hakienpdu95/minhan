<?php

use Illuminate\Support\Facades\Route;
use Modules\GapAnalysis\Http\Controllers\GapAnalysisController;
use Modules\GapAnalysis\Http\Controllers\GapSummaryController;

// breakglass: super-admin phải nêu lý do trước khi xem kết quả năng lực của người khác đơn vị.
Route::middleware(['auth', 'breakglass'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('gap-analyses', [GapAnalysisController::class, 'index'])->name('gap-analyses.index');
    Route::post('gap-analyses/run', [GapAnalysisController::class, 'run'])->name('gap-analyses.run');
    Route::get('gap-analyses/{gap_analysis}', [GapAnalysisController::class, 'show'])->name('gap-analyses.show');
});

// Bản tổng hợp chỉ có số người, không có tên. Ai xem số thật, ai xem bản đã ẩn: GapSummaryTable.
Route::middleware(['auth'])->group(function () {
    Route::controller(GapSummaryController::class)->prefix('dashboard/gap-summaries')->name('backend.gap-summaries.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{summary}', 'show')->name('show')->whereUuid('summary');
        Route::post('{summary}/finalize', 'finalize')->name('finalize')->whereUuid('summary');
        Route::delete('{summary}', 'destroy')->name('destroy')->whereUuid('summary');
    });
    Route::get('backend/api/gap-summaries/{summary}', [GapSummaryController::class, 'api'])->name('backend.api.gap-summaries.show')->whereUuid('summary');
});
