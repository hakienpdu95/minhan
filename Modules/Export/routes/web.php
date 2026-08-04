<?php

use Illuminate\Support\Facades\Route;
use Modules\Export\Http\Controllers\ExportRequestController;

/*
|--------------------------------------------------------------------------
| Export Module — Web Routes
|--------------------------------------------------------------------------
| SRS01-FR-OPS-002 (GAP_ANALYSIS_v1.0.md §3.3 OPS-02): export dữ liệu nhạy
| cảm phải qua approval; file chỉ tải được qua route "download" — bảo vệ 2
| lớp: middleware 'signed' (Laravel temporary signed URL, tự hết hạn theo
| chữ ký) + business-rule expires_at trong DownloadExportFileAction.
*/

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::get('export-requests', [ExportRequestController::class, 'index'])->name('export-requests.index');
    Route::get('export-requests/{exportRequest}', [ExportRequestController::class, 'show'])->name('export-requests.show');
    Route::post('export-requests/{exportRequest}/approve', [ExportRequestController::class, 'approve'])->name('export-requests.approve');
    Route::post('export-requests/{exportRequest}/reject', [ExportRequestController::class, 'reject'])->name('export-requests.reject');

    Route::get('export-requests/{exportRequest}/download', [ExportRequestController::class, 'download'])
        ->middleware('signed')
        ->name('export-requests.download');
});
