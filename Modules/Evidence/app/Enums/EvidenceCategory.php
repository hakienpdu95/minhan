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
            self::Log => 'Nhật ký/Log hệ thống',
            self::Review360 => 'Đánh giá đồng cấp (360)',
        };
    }
}
