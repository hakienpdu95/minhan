<?php

use Illuminate\Support\Facades\Route;
use Modules\Twin\Http\Controllers\TwinNodeController;

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('twin', [TwinNodeController::class, 'myTwin'])->name('twin.my');
    Route::get('twin/nodes', [TwinNodeController::class, 'index'])->name('twin.nodes.index')->middleware('breakglass'); // super-admin nêu lý do trước, nếu không danh sách sẽ trống
    Route::get('twin/nodes/{node}', [TwinNodeController::class, 'show'])->name('twin.nodes.show')->middleware('breakglass');
    Route::post('twin/nodes/{node}/snapshots/{snapshot}/verify-hash', [TwinNodeController::class, 'verifyHash'])
        ->name('twin.nodes.verify-hash');
});
