<?php

use Illuminate\Support\Facades\Route;
use Modules\Appraisal\Http\Controllers\Api\AppraisalCycleApiController;
use Modules\Appraisal\Http\Controllers\Api\AppraisalFormApiController;
use Modules\Appraisal\Http\Controllers\AppraisalAssignmentController;
use Modules\Appraisal\Http\Controllers\AppraisalCycleController;
use Modules\Appraisal\Http\Controllers\AppraisalFormController;

Route::middleware(['auth'])->prefix('backend/api')->name('backend.api.')->group(function () {
    Route::get('appraisal-cycles', [AppraisalCycleApiController::class, 'index'])->name('appraisal-cycles');
    Route::get('appraisal-forms', [AppraisalFormApiController::class, 'index'])->name('appraisal-forms');
});

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    // breakglass: super-admin phải nêu lý do trước khi mở điểm, phiếu của một người.
    Route::resource('appraisal-cycles', AppraisalCycleController::class)->except(['show', 'edit']);
    Route::get('appraisal-cycles/{appraisal_cycle}/edit', [AppraisalCycleController::class, 'edit'])->name('appraisal-cycles.edit')->middleware('breakglass');
    // Trang giám sát cũ đã gộp vào trang của đợt.
    Route::get('appraisal-cycles/{appraisal_cycle}/dashboard', fn (string $appraisal_cycle) => redirect()->route('backend.appraisal-cycles.edit', $appraisal_cycle));

    Route::get('appraisal-cycles/{appraisal_cycle}/subjects/{person}', [AppraisalCycleController::class, 'subjectDashboard'])
        ->name('appraisal-cycles.subjects.show')->middleware('breakglass');

    Route::post('appraisal-cycles/{cycle}/assignments', [AppraisalAssignmentController::class, 'store'])
        ->name('appraisal-cycles.assignments.store');
    Route::delete('appraisal-cycles/{cycle}/assignments/{assignment}', [AppraisalAssignmentController::class, 'destroy'])
        ->name('appraisal-cycles.assignments.destroy');

    Route::get('appraisal-forms', [AppraisalFormController::class, 'index'])->name('appraisal-forms.index');
    Route::get('appraisal-forms/{form}', [AppraisalFormController::class, 'show'])->name('appraisal-forms.show')->middleware('breakglass');
    Route::post('appraisal-forms/{form}/criterion-results', [AppraisalFormController::class, 'storeCriterionResult'])
        ->name('appraisal-forms.criterion-results.store');
    Route::post('appraisal-forms/{form}/submit', [AppraisalFormController::class, 'submit'])->name('appraisal-forms.submit');
    Route::post('appraisal-forms/{form}/complete', [AppraisalFormController::class, 'complete'])->name('appraisal-forms.complete')->middleware('breakglass');
    Route::post('appraisal-forms/{form}/void', [AppraisalFormController::class, 'void'])->name('appraisal-forms.void')->middleware('breakglass');
});
