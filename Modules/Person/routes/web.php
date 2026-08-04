<?php

use Illuminate\Support\Facades\Route;
use Modules\Person\Http\Controllers\InvitationController;
use Modules\Person\Http\Controllers\PersonController;
use Modules\Person\Http\Controllers\PersonImportController;

/*
|--------------------------------------------------------------------------
| Person Module — Web Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::resource('persons', PersonController::class);

    Route::resource('invitations', InvitationController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('invitations/{invitation}/revoke', [InvitationController::class, 'revoke'])->name('invitations.revoke');
    Route::post('invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('invitations.resend');

    // ── Import cơ cấu & người dùng (OPS-01 — GAP_ANALYSIS_v1.0.md §3.3) ──────
    Route::get('person-imports/create', [PersonImportController::class, 'create'])->name('person-imports.create');
    Route::post('person-imports', [PersonImportController::class, 'store'])->name('person-imports.store');
    Route::get('person-imports/{batch}', [PersonImportController::class, 'show'])->name('person-imports.show');
    Route::post('person-imports/{batch}/commit', [PersonImportController::class, 'commit'])->name('person-imports.commit');
});

// ── Accept invitation — public, xác thực bằng token, không cần auth ─────────
Route::get('invite/{token}', [InvitationController::class, 'showAccept'])->name('invitations.accept.show');
Route::post('invite/{token}', [InvitationController::class, 'accept'])->name('invitations.accept.store');
