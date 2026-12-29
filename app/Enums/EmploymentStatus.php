<?php

namespace App\Enums;

enum EmploymentStatus: string
{
    case Employed   = 'employed';
    case Unemployed = 'unemployed';
    case Inactive   = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Employed   => 'Đang làm việc',
            self::Unemployed => 'Thất nghiệp',
            self::Inactive   => 'Không tham gia lực lượng lao động',
        };
    }
}
