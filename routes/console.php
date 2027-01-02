<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Services\Import\WebImport;
use Illuminate\Support\Facades\Schedule;
use Modules\Auth\Models\SocialAccount;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lịch chạy cho WorkflowAutomation/KcItem/Sop/JobPosting/Task/BusinessProject/KpiGoal/Survey đã
// bị gỡ cùng các module đó (cleanup/remove-non-competency-modules).

// Passport Phase 0: auto-suspend membership đã quá contract_end_date
Schedule::command('passport:auto-suspend-expired')
    ->name('passport:auto-suspend-expired')
    ->dailyAt('01:00')
    ->onOneServer();

// Passport Phase 0: weekly report thành viên không hoạt động > 45 ngày
Schedule::command('passport:flag-inactive-members')
    ->name('passport:flag-inactive-members')
    ->weeklyOn(1, '08:00')
    ->onOneServer();

Schedule::command('memberships:verify-sync')
    ->name('memberships:verify-sync')
    ->dailyAt('02:00')
    ->onOneServer();

Schedule::command('evidence:expire-verifications')
    ->name('evidence:expire-verifications')
    ->dailyAt('01:00')
    ->onOneServer();

// Xóa danh tính người đã rút đồng ý; không làm gì khi chưa đặt IDENTITY_ERASE_AFTER_DAYS
Schedule::command('identity:erase-withdrawn')
    ->name('identity:erase-withdrawn')
    ->dailyAt('02:30')
    ->onOneServer();

Schedule::command('periods:remind-deadlines')
    ->name('periods:remind-deadlines')
    ->dailyAt('07:30')
    ->onOneServer();

// Số toàn hệ thống của kỳ chưa chốt, tính trước để người mở trang không phải chờ
Schedule::command('figures:warm')
    ->name('figures:warm')
    ->everyTenMinutes()
    ->between('6:00', '22:00')
    ->withoutOverlapping()
    ->onOneServer();

// File CSV tải lên rồi bỏ dở ở bước xem trước
Schedule::call(fn () => app(WebImport::class)->purge())->hourly()->name('imports:purge-staged');

// Social Auth: xóa token đã hết hạn > 30 ngày (giảm dữ liệu nhạy cảm lưu trữ)
Schedule::call(function () {
    SocialAccount::where('token_expires_at', '<', now()->subDays(30))->update([
        'access_token'  => null,
        'refresh_token' => null,
    ]);
})->weekly()->name('social-auth:cleanup-expired-tokens')->onOneServer();
