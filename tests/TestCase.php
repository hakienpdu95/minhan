<?php

namespace Tests;

use App\Enums\LaborProfileStatus;
use App\Models\LaborProfile;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Actions\WriteActivityLogAction;
use Modules\ActivityLog\Core\ActivityLogger;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Test đã nằm sẵn trong một giao dịch; tính từ mức đó thì chỗ ghi nhật ký ngoài giao dịch mới lộ ra. */
    protected function setUp(): void
    {
        parent::setUp();
        // Phần lớn test kiểm công thức bằng số đúng. Làm tròn ở kỳ mở có test riêng (OpenPeriodEstimateTest).
        // Số dùng chung trong một phút cũng vậy (LoadSafetyTest).
        config(['reporting.open_period_rounding' => 1, 'reporting.shared_seconds' => 0]);
        ActivityLogger::$outerLevel = DB::transactionLevel();
    }

    /** Chạy $action trong lúc nhật ký hỏng: phải báo lỗi 500, không được âm thầm bỏ qua. */
    protected function withBrokenLog(Closure $action): void
    {
        $this->mock(WriteActivityLogAction::class)->shouldReceive('handle')->atLeast()->once()->andThrow(new RuntimeException('Hỏng nhật ký'));
        $action()->assertStatus(500);
        $this->app->forgetInstance(WriteActivityLogAction::class);
    }

    /** Hồ sơ đã được xác nhận, để vào số tổng hợp. Luật xác nhận có test riêng (LaborProfileConfirmationTest). */
    protected function confirmed(LaborProfile $profile): LaborProfile
    {
        $this->confirmAll($profile->period_id, $profile->id);

        return $profile->refresh();
    }

    protected function confirmAll(string $periodId, ?string $profileId = null): void
    {
        DB::table('labor_profiles')->where('period_id', $periodId)->when($profileId, fn ($q) => $q->where('id', $profileId))
            ->update(['status' => LaborProfileStatus::Confirmed->value, 'confirmed_at' => now(), 'confirmed_by' => User::where('email', 'regulator@demo.test')->value('id')]);
    }

    /** Test không bao giờ chạm CSDL đang dùng. Tạo CSDL test: php artisan test:database */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();
        $database = config('database.connections.' . config('database.default') . '.database');
        if ($database !== ':memory:' && ! str_ends_with((string) $database, '_test')) {
            throw new RuntimeException("Test đang trỏ vào CSDL \"{$database}\". Chỉ chạy trên CSDL có tên kết thúc bằng _test.");
        }
    }
}
