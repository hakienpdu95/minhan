<?php

use Illuminate\Support\Facades\Route;
use Modules\CompetencyFramework\Http\Controllers\CompetencyFrameworkController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('competencyframeworks', CompetencyFrameworkController::class)->names('competencyframework');
});
