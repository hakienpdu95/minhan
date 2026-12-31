<?php

use Illuminate\Support\Facades\Route;
use Modules\Evidence\Http\Controllers\Api\EvidenceApiController;
use Modules\Evidence\Http\Controllers\EvidenceClarificationReplyController;
use Modules\Evidence\Http\Controllers\EvidenceClarificationRequestController;
use Modules\Evidence\Http\Controllers\EvidenceController;
use Modules\Evidence\Http\Controllers\EvidenceCriterionMappingController;
use Modules\Evidence\Http\Controllers\EvidenceVerificationController;

Route::middleware(['auth'])->prefix('backend/api')->name('backend.api.')->group(function () {
    Route::get('evidences', [EvidenceApiController::class, 'index'])->name('evidences');
});

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('evidences', [EvidenceController::class, 'index'])->name('evidences.index');
    Route::get('evidences/create', [EvidenceController::class, 'create'])->name('evidences.create');
    Route::post('evidences', [EvidenceController::class, 'store'])->name('evidences.store');
    Route::get('evidences/{evidence}', [EvidenceController::class, 'show'])->name('evidences.show')->middleware('breakglass');
    Route::get('evidences/{evidence}/files/{file}/download', [EvidenceController::class, 'download'])->name('evidences.files.download')->middleware('breakglass');
    Route::get('evidences/{evidence}/files/{file}/preview', [EvidenceController::class, 'preview'])->name('evidences.files.preview')->middleware('breakglass');
    Route::get('evidences/{evidence}/download-all', [EvidenceController::class, 'downloadAll'])->name('evidences.download-all')->middleware('breakglass');
    Route::delete('evidences/{evidence}', [EvidenceController::class, 'destroy'])->name('evidences.destroy');
    Route::post('evidences/{evidence}/withdraw', [EvidenceController::class, 'withdraw'])->name('evidences.withdraw');

    Route::get('evidence-verifications', [EvidenceVerificationController::class, 'index'])->name('evidence-verifications.index');
    Route::post('evidences/{evidence}/verification', [EvidenceVerificationController::class, 'store'])->name('evidences.verification.store');

    Route::post('evidences/{evidence}/clarification-requests', [EvidenceClarificationRequestController::class, 'store'])->name('evidences.clarification-requests.store');
    Route::post('clarification-requests/{clarification_request}/resolve', [EvidenceClarificationRequestController::class, 'resolve'])->name('clarification-requests.resolve');
    Route::post('clarification-requests/{clarification_request}/replies', [EvidenceClarificationReplyController::class, 'store'])->name('clarification-requests.replies.store');

    Route::post('evidences/{evidence}/criterion-mappings', [EvidenceCriterionMappingController::class, 'store'])->name('evidences.criterion-mappings.store');
    Route::post('criterion-mappings/{mapping}/confirm', [EvidenceCriterionMappingController::class, 'confirm'])->name('criterion-mappings.confirm');
    Route::post('criterion-mappings/{mapping}/reject', [EvidenceCriterionMappingController::class, 'reject'])->name('criterion-mappings.reject');
    Route::delete('criterion-mappings/{mapping}', [EvidenceCriterionMappingController::class, 'destroy'])->name('criterion-mappings.destroy');
});
