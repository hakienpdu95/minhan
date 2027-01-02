<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Tên gọi đổi theo nơi triển khai, lấy từ config/reporting.php. Không viết thẳng tên tỉnh, sở vào màn hình hay thông báo. */
final class Wording
{
    /** Đứng đầu câu: "Toàn tỉnh", "Toàn doanh nghiệp"... */
    public static function scope(): string
    {
        return (string) config('reporting.scope_label');
    }

    /** Đứng giữa câu: "toàn tỉnh". */
    public static function scopeInline(): string
    {
        return Str::lcfirst(self::scope());
    }

    /** Người thu thập số liệu theo địa bàn được gán. */
    public static function areaOfficer(): string
    {
        return (string) config('reporting.area_officer_label');
    }

    /** Cơ quan kiểm tra, xác nhận số liệu của các đơn vị. */
    public static function reviewer(): string
    {
        return (string) config('reporting.reviewer_label');
    }
}
