<?php

namespace Modules\ActivityLog\Core;

use App\Enums\AuditResult;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\ActivityLog\Actions\WriteActivityLogAction;
use Modules\ActivityLog\Enums\LogLevel;

final class ActivityLogger
{
    /** Số giao dịch bọc sẵn bên ngoài. Test chạy trong một giao dịch nên đặt là 1, để vẫn bắt được chỗ gọi record() ngoài giao dịch. */
    public static int $outerLevel = 0;

    /**
     * Ghi nhật ký bắt buộc: không ghi được thì ném lỗi. Gọi trong cùng DB::transaction với thay đổi nghiệp vụ để cả hai cùng thành công hoặc cùng hoàn tác.
     * Dùng cho thao tác sửa, xóa dữ liệu phải tra lại được; log() chỉ hợp với việc không đổi dữ liệu, như đăng nhập, bị từ chối quyền, xem trước file.
     */
    public static function record(string $module, string $action, mixed $subject, array $context = [], LogLevel $level = LogLevel::Info, ?string $purpose = null): void
    {
        if (DB::transactionLevel() <= self::$outerLevel) {
            throw new LogicException("Nhật ký {$module}.{$action} phải ghi trong cùng giao dịch với thay đổi.");
        }
        WriteActivityLogAction::run(app(LogEntryBuilder::class)->build($module, $action, $subject, $context, $level, null, $purpose, AuditResult::Allowed));
    }

    public static function log(
        string      $module,
        string      $action,
        mixed       $subject     = null,
        array       $context     = [],
        LogLevel    $level       = LogLevel::Info,
        ?string     $description = null,
        ?string     $purpose     = null,
        AuditResult $result      = AuditResult::Allowed,
    ): void {
        if ($level->value < config('activitylog_module.min_level', LogLevel::Info->value)) {
            return;
        }

        try {
            $entry = app(LogEntryBuilder::class)->build(
                $module, $action, $subject, $context, $level, $description, $purpose, $result
            );
            // Ghi đồng bộ — không dùng queue để đơn giản hoá hệ thống
            WriteActivityLogAction::run($entry);
        } catch (\Throwable $e) {
            logger()->error('[ActivityLog] write failed', [
                'module' => $module,
                'action' => $action,
                'error'  => $e->getMessage(),
            ]);
        }
    }

    public static function denied(string $module, string $action, mixed $subject = null, array $context = [], ?string $purpose = null): void
    {
        self::log($module, $action, $subject, $context, LogLevel::Warning, null, $purpose, AuditResult::Denied);
    }

    public static function info(string $m, string $a, mixed $s = null, array $c = []): void
    {
        self::log($m, $a, $s, $c, LogLevel::Info);
    }

    public static function warning(string $m, string $a, mixed $s = null, array $c = []): void
    {
        self::log($m, $a, $s, $c, LogLevel::Warning);
    }
}
