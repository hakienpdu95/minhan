<?php

namespace Tests;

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
        ActivityLogger::$outerLevel = DB::transactionLevel();
    }

    /** Chạy $action trong lúc nhật ký hỏng: phải báo lỗi 500, không được âm thầm bỏ qua. */
    protected function withBrokenLog(Closure $action): void
    {
        $this->mock(WriteActivityLogAction::class)->shouldReceive('handle')->atLeast()->once()->andThrow(new RuntimeException('Hỏng nhật ký'));
        $action()->assertStatus(500);
        $this->app->forgetInstance(WriteActivityLogAction::class);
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
