<?php

use Illuminate\Support\Facades\Route;
use Modules\DecisionLog\Http\Controllers\OpenDecisionController;

/*
|--------------------------------------------------------------------------
| DecisionLog Module — Web Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('open-decisions', [OpenDecisionController::class, 'index'])->name('open-decisions.index');
    Route::get('open-decisions/{open_decision}', [OpenDecisionController::class, 'show'])->name('open-decisions.show');
    Route::post('open-decisions/{open_decision}/decide', [OpenDecisionController::class, 'decide'])->name('open-decisions.decide');
});
