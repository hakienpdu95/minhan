<?php

use Illuminate\Support\Facades\Route;
use Modules\CompetencyFramework\Http\Controllers\Api\CompetencyFrameworkApiController;
use Modules\CompetencyFramework\Http\Controllers\CompetencyFrameworkController;

Route::middleware(['auth'])->prefix('backend/api')->name('backend.api.')->group(function () {
    Route::get('competency-frameworks', [CompetencyFrameworkApiController::class, 'index'])->name('competency-frameworks');
});

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::resource('competency-frameworks', CompetencyFrameworkController::class)->except(['show', 'update']);

    Route::get('competency-frameworks/{competency_framework}/tree', [CompetencyFrameworkController::class, 'getTree'])
        ->name('competency-frameworks.tree');

    Route::post('competency-frameworks/{competency_framework}/tree', [CompetencyFrameworkController::class, 'saveTree'])
        ->name('competency-frameworks.tree.save');

    Route::post('competency-frameworks/{competency_framework}/new-version', [CompetencyFrameworkController::class, 'newVersion'])
        ->name('competency-frameworks.new-version');

    Route::get('competency-frameworks-available-competencies', [CompetencyFrameworkController::class, 'availableCompetencies'])
        ->name('competency-frameworks.available-competencies');
});
