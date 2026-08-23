<?php

use Illuminate\Support\Facades\Route;
use Modules\Twin\Http\Controllers\TwinNodeController;

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('twin', [TwinNodeController::class, 'myTwin'])->name('twin.my');
    Route::get('twin/history', [TwinNodeController::class, 'history'])->name('twin.history');
    Route::get('twin/nodes', [TwinNodeController::class, 'index'])->name('twin.nodes.index');
    Route::get('twin/nodes/{node}', [TwinNodeController::class, 'show'])->name('twin.nodes.show');
    Route::post('twin/nodes/{node}/snapshots/{snapshot}/verify-hash', [TwinNodeController::class, 'verifyHash'])
        ->name('twin.nodes.verify-hash');
});
