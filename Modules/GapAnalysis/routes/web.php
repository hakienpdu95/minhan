<?php

use Illuminate\Support\Facades\Route;
use Modules\GapAnalysis\Http\Controllers\GapAnalysisController;

// breakglass: super-admin phải nêu lý do trước khi xem kết quả năng lực của người khác đơn vị.
Route::middleware(['auth', 'breakglass'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('gap-analyses', [GapAnalysisController::class, 'index'])->name('gap-analyses.index');
    Route::post('gap-analyses/run', [GapAnalysisController::class, 'run'])->name('gap-analyses.run');
    Route::get('gap-analyses/{gap_analysis}', [GapAnalysisController::class, 'show'])->name('gap-analyses.show');
});
