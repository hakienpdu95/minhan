<?php

use Illuminate\Support\Facades\Route;
use Modules\RoleProfile\Http\Controllers\Api\JobCategoryApiController;
use Modules\RoleProfile\Http\Controllers\Api\JobPositionApiController;
use Modules\RoleProfile\Http\Controllers\Api\RoleProfileApiController;
use Modules\RoleProfile\Http\Controllers\JobCategoryController;
use Modules\RoleProfile\Http\Controllers\JobPositionController;
use Modules\RoleProfile\Http\Controllers\RoleProfileCompetencyController;
use Modules\RoleProfile\Http\Controllers\RoleProfileController;
use Modules\RoleProfile\Http\Controllers\RoleProfileIssueController;
use Modules\RoleProfile\Http\Controllers\RoleProfileRequirementController;
use Modules\RoleProfile\Http\Controllers\RoleProfileTaskController;
use Modules\RoleProfile\Http\Controllers\RoleProfileVersionController;

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('job-categories', [JobCategoryController::class, 'index'])->name('job-categories.index');

    Route::resource('job-positions', JobPositionController::class)->except('show');

    Route::resource('role-profiles', RoleProfileController::class)->except('show');

    Route::put('role-profiles/{role_profile}/framework', [RoleProfileController::class, 'framework'])
        ->name('role-profiles.framework');

    Route::post('role-profiles/{role_profile}/new-version', [RoleProfileVersionController::class, 'store'])
        ->name('role-profiles.new-version');

    Route::post('role-profiles/{role_profile}/tasks', [RoleProfileTaskController::class, 'store'])
        ->name('role-profiles.tasks.store');
    Route::put('role-profiles/{role_profile}/tasks/{task}', [RoleProfileTaskController::class, 'update'])->scopeBindings()
        ->name('role-profiles.tasks.update');
    Route::put('role-profiles/{role_profile}/issues/{issue}', [RoleProfileIssueController::class, 'update'])->scopeBindings()
        ->name('role-profiles.issues.update');
    Route::delete('role-profiles/{role_profile}/tasks/{task}', [RoleProfileTaskController::class, 'destroy'])->scopeBindings()
        ->name('role-profiles.tasks.destroy');

    Route::controller(RoleProfileRequirementController::class)->prefix('role-profiles/{role_profile}/requirements')->name('role-profiles.requirements.')->scopeBindings()->group(function () {
        Route::post('/', 'store')->name('store');
        Route::post('{requirement}/confirm', 'confirm')->name('confirm');
        Route::delete('{requirement}', 'destroy')->name('destroy');
    });

    Route::post('role-profiles/{role_profile}/competencies', [RoleProfileCompetencyController::class, 'store'])
        ->name('role-profiles.competencies.store');
    Route::put('role-profiles/{role_profile}/competencies/{competency}', [RoleProfileCompetencyController::class, 'update'])->scopeBindings()
        ->name('role-profiles.competencies.update');
    Route::delete('role-profiles/{role_profile}/competencies/{competency}', [RoleProfileCompetencyController::class, 'destroy'])
        ->name('role-profiles.competencies.destroy');
});

Route::middleware(['auth'])->prefix('backend/api')->name('backend.api.')->group(function () {
    Route::get('job-categories', [JobCategoryApiController::class, 'index'])
        ->name('job-categories');

    Route::get('role-profiles', [RoleProfileApiController::class, 'index'])
        ->name('role-profiles');

    Route::get('role-profiles/competency-sources', [RoleProfileApiController::class, 'competencySources'])
        ->name('role-profiles.competency-sources');

    Route::get('job-positions', [JobPositionApiController::class, 'index'])
        ->name('job-positions');

    Route::get('job-positions/tree', [JobPositionApiController::class, 'tree'])
        ->name('job-positions.tree');

    Route::get('job-positions/suggestions', [JobPositionApiController::class, 'suggestions'])
        ->name('job-positions.suggestions');
});
