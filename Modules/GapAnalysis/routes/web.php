<?php

use Illuminate\Support\Facades\Route;
use Modules\GapAnalysis\Http\Controllers\GapSummaryController;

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
