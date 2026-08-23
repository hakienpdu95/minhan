<?php

use Illuminate\Support\Facades\Route;
use Modules\RulesEngine\Http\Controllers\Api\ScoringRuleFamilyApiController;
use Modules\RulesEngine\Http\Controllers\RuleVersionDefinitionController;
use Modules\RulesEngine\Http\Controllers\ScoringRuleFamilyController;
use Modules\RulesEngine\Http\Controllers\ScoringRuleVersionController;

Route::middleware(['auth'])->prefix('backend/api')->name('backend.api.')->group(function () {
    Route::get('scoring-rule-families', [ScoringRuleFamilyApiController::class, 'index'])->name('scoring-rule-families');
});

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::resource('scoring-rule-families', ScoringRuleFamilyController::class)->except(['show', 'update']);

    Route::post('scoring-rule-families/{family}/versions', [ScoringRuleVersionController::class, 'store'])
        ->name('scoring-rule-families.versions.store');
    Route::post('scoring-rule-families/{family}/versions/{version}/new-version', [ScoringRuleVersionController::class, 'newVersion'])
        ->name('scoring-rule-families.versions.new-version');
    Route::delete('scoring-rule-families/{family}/versions/{version}', [ScoringRuleVersionController::class, 'destroy'])
        ->name('scoring-rule-families.versions.destroy');

    Route::post('scoring-rule-families/{family}/versions/{version}/definitions', [RuleVersionDefinitionController::class, 'store'])
        ->name('scoring-rule-families.versions.definitions.store');
    Route::delete('scoring-rule-families/{family}/versions/{version}/definitions/{definition}', [RuleVersionDefinitionController::class, 'destroy'])
        ->name('scoring-rule-families.versions.definitions.destroy');
});
