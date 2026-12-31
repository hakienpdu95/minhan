<?php

namespace Modules\Evidence\Enums;

enum EvidenceCategory: string
{
    case Certificate = 'certificate';
    case Product = 'product';
    case Log = 'log';
    case Review360 = '360_review';

    public function label(): string
    {
        return match ($this) {
            self::Certificate => 'Chứng chỉ/Bằng cấp',
            self::Product => 'Sản phẩm công việc/Dự án',
            self::Log => 'Nhật ký công việc',
            self::Review360 => 'Đánh giá đồng cấp (360)',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Certificate => 'Bằng, chứng chỉ, giấy chứng nhận hoàn thành khóa học.',
            self::Product => 'Kết quả đã làm ra: báo cáo, bảng số liệu, thiết kế, hồ sơ dự án.',
            self::Log => 'Ghi nhận việc đã làm theo thời gian: sổ giao nhận, bảng phân công, lịch sử thao tác.',
            self::Review360 => 'Nhận xét của cấp trên, đồng nghiệp, cấp dưới hoặc người được phục vụ.',
        };
    }
}
