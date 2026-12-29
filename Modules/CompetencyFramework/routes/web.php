<?php

use Illuminate\Support\Facades\Route;
use Modules\CompetencyFramework\Http\Controllers\Api\CompetencyFrameworkApiController;
use Modules\CompetencyFramework\Http\Controllers\CompetencyFrameworkController;
use Modules\CompetencyFramework\Http\Controllers\FrameworkImportController;
use Modules\CompetencyFramework\Http\Controllers\OpenFrameworkController;

// Tra cứu công khai, không cần đăng nhập.
Route::get('tra-cuu/khung-nang-luc', OpenFrameworkController::class)->middleware('throttle:60,1')->name('open-frameworks.index');

Route::middleware(['auth'])->prefix('backend/api')->name('backend.api.')->group(function () {
    Route::get('competency-frameworks', [CompetencyFrameworkApiController::class, 'index'])->name('competency-frameworks');
});

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    // Đặt trước resource để "import" không bị hiểu là mã khung.
    Route::prefix('competency-frameworks/import')->name('competency-frameworks.import')->controller(FrameworkImportController::class)->group(function () {
        Route::get('/', 'create');
        Route::post('/', 'store')->name('.store');
        Route::get('template/{format}', 'template')->whereIn('format', ['json', 'csv'])->name('.template');
        Route::get('{token}', 'preview')->name('.preview');
        Route::post('{token}/commit', 'commit')->name('.commit');
        Route::post('{token}/discard', 'discard')->name('.discard');
    });
    Route::get('competency-frameworks/{competency_framework}/export/{format}', [FrameworkImportController::class, 'export'])
        ->whereIn('format', ['json', 'csv'])->name('competency-frameworks.export');

    Route::resource('competency-frameworks', CompetencyFrameworkController::class)->except('show');

    Route::prefix('competency-frameworks/{competency_framework}')->name('competency-frameworks.')->controller(CompetencyFrameworkController::class)->group(function () {
        Route::post('submit', 'submit')->name('submit');
        Route::post('approve', 'approve')->name('approve');
        Route::post('return', 'sendBack')->name('return');
        Route::delete('standards/{code}', 'removeStandard')->name('standards.destroy');
    });

    Route::post('competency-frameworks/{competency_framework}/new-version', [CompetencyFrameworkController::class, 'newVersion'])
        ->name('competency-frameworks.new-version');
});
