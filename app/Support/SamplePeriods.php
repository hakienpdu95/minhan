<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Kỳ giả lập (mã MOCK-*). Kỳ giả lập đã chốt bị CSDL khóa như mọi kỳ khác; chỉ lệnh gỡ dữ liệu mẫu mở được, bằng một biến của riêng kết nối
 * đang chạy lệnh. Trên production không mở được và không tạo được kỳ giả lập.
 */
final class SamplePeriods
{
    public const PREFIX = 'MOCK-';

    /** Các trigger khóa kỳ đọc biến này; xem migration 2027_01_02_040100. */
    public const VARIABLE = '@minhan_sample_cleanup';

    public static function isSample(string $code): bool
    {
        return str_starts_with(strtoupper($code), self::PREFIX);
    }

    public static function unlocked(Closure $action): mixed
    {
        DemoData::refuseInProduction();
        DB::statement('SET ' . self::VARIABLE . ' = 1');
        try {
            return $action();
        } finally {
            DB::statement('SET ' . self::VARIABLE . ' = NULL');
        }
    }
}
