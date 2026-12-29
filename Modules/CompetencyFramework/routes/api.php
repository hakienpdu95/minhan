<?php

use Illuminate\Support\Facades\Route;
use Modules\CompetencyFramework\Http\Controllers\Api\OpenFrameworkApiController;

// Tra cứu công khai, chỉ GET. Nhóm "api" đã giới hạn 30 lần/phút mỗi địa chỉ IP khi không đăng nhập.
Route::prefix('v1/open-frameworks')->name('open-frameworks.')->controller(OpenFrameworkApiController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{code}/standards', 'standards')->name('standards');
});
