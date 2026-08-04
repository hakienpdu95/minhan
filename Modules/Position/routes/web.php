<?php

use Illuminate\Support\Facades\Route;
use Modules\Position\Http\Controllers\PositionController;

/*
|--------------------------------------------------------------------------
| Position Module — Web Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::resource('positions', PositionController::class);
});
