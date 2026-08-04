<?php

use Illuminate\Support\Facades\Route;
use Modules\RoleScope\Http\Controllers\Api\RoleScopeApiController;
use Modules\RoleScope\Http\Controllers\DelegationController;
use Modules\RoleScope\Http\Controllers\PermissionCatalogController;
use Modules\RoleScope\Http\Controllers\RoleScopeController;

/*
|--------------------------------------------------------------------------
| RoleScope Module — Web Routes
|--------------------------------------------------------------------------
*/

// ── Backend CRUD ────────────────────────────────────────────────────────────
Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    // Must be before resource to avoid {role_scope} binding capturing "api"
    Route::get('role-scopes/api/org-data', [RoleScopeController::class, 'apiOrgData'])
        ->name('role-scopes.api.org-data');

    Route::resource('role-scopes', RoleScopeController::class);
    Route::post('role-scopes/{role_scope}/approve', [RoleScopeController::class, 'approve'])->name('role-scopes.approve');
    Route::post('role-scopes/{role_scope}/reject', [RoleScopeController::class, 'reject'])->name('role-scopes.reject');

    // ── Delegation (RBAC-03 — GAP_ANALYSIS_v1.0.md §3.3) ────────────────────
    Route::resource('delegations', DelegationController::class)->only(['index', 'create', 'store', 'show', 'destroy']);

    // ── Permission catalog (RBAC-01/02 — GAP_ANALYSIS_v1.0.md §3.3) ─────────
    Route::get('permission-catalog', [PermissionCatalogController::class, 'index'])->name('permission-catalog.index');
});

// ── Backend JSON API for Tabulator ──────────────────────────────────────────
Route::middleware(['auth'])->prefix('backend/api')->name('backend.api.')->group(function () {
    Route::get('role-scopes', [RoleScopeApiController::class, 'index'])->name('role-scopes');
});
