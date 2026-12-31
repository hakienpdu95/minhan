<?php

namespace App\Support;

use App\Enums\ReportingPeriodStatus;
use App\Models\ReportingPeriod;

/**
 * Số người của kỳ chưa chốt, khi đưa cho người ngoài đơn vị: làm tròn tới bội gần nhất của 5, sau khi đã ẩn nhóm ít người. Không làm tròn thì xem
 * trước và sau khi một hồ sơ được xác nhận là biết người đó thuộc nhóm nào. Kỳ đã chốt và số của chính đơn vị giữ nguyên.
 *
 * Giới hạn: ranh giới làm tròn cố định (7 thành 5, 8 thành 10), nên ai theo dõi đúng lúc số vượt ranh giới vẫn đoán được có thay đổi.
 */
final class OpenPeriodEstimate
{
    public static function applies(ReportingPeriod $period): bool
    {
        return $period->status !== ReportingPeriodStatus::Locked && self::step() > 1;
    }

    public static function round(?int $n): ?int
    {
        return $n === null ? null : (int) (round($n / self::step()) * self::step());
    }

    /**
     * @param  array<array-key, int|null>  $counts
     * @return array<array-key, int|null>
     */
    public static function all(array $counts): array
    {
        return array_map(self::round(...), $counts);
    }

    public static function label(): string
    {
        return '≈ Ước tính, làm tròn đến ' . self::step();
    }

    /** 1 = không làm tròn. */
    private static function step(): int
    {
        return max(1, (int) config('reporting.open_period_rounding'));
    }
}
