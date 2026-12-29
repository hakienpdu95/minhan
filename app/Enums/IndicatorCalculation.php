<?php

namespace App\Enums;

enum IndicatorCalculation: string
{
    case Absolute = 'absolute';
    case Ratio    = 'ratio';
    case Index    = 'index';

    public function label(): string
    {
        return match ($this) {
            self::Absolute => 'Giá trị tuyệt đối',
            self::Ratio    => 'Tử số / mẫu số',
            self::Index    => 'Chỉ số tổng hợp (tính ngoài, chỉ lưu kết quả)',
        };
    }
}
