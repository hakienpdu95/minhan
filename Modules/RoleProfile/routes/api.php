<?php

use Illuminate\Support\Facades\Route;
use Modules\RoleProfile\Http\Controllers\RoleProfileController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('roleprofiles', RoleProfileController::class)->names('roleprofile');
});
