<?php

use Illuminate\Support\Facades\Route;
use Modules\RulesEngine\Http\Controllers\RulesEngineController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('rulesengines', RulesEngineController::class)->names('rulesengine');
});
