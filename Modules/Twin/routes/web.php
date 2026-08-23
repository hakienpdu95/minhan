<?php

use Illuminate\Support\Facades\Route;
use Modules\Twin\Http\Controllers\Api\MyTwinNodeApiController;
use Modules\Twin\Http\Controllers\Api\TwinStateNodeApiController;
use Modules\Twin\Http\Controllers\TwinNodeController;

Route::middleware(['auth'])->prefix('backend/api')->name('backend.api.')->group(function () {
    Route::get('twin/my-nodes', [MyTwinNodeApiController::class, 'index'])->name('twin.my-nodes');
    Route::get('twin/nodes', [TwinStateNodeApiController::class, 'index'])->name('twin.nodes');
});

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('twin', [TwinNodeController::class, 'myTwin'])->name('twin.my');
    Route::get('twin/history', [TwinNodeController::class, 'history'])->name('twin.history');
    Route::get('twin/nodes', [TwinNodeController::class, 'index'])->name('twin.nodes.index');
    Route::get('twin/nodes/{node}', [TwinNodeController::class, 'show'])->name('twin.nodes.show')->middleware('breakglass');
    Route::post('twin/nodes/{node}/snapshots/{snapshot}/verify-hash', [TwinNodeController::class, 'verifyHash'])
        ->name('twin.nodes.verify-hash');
});
