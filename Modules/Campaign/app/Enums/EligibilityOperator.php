<?php

namespace Modules\Campaign\Enums;

enum EligibilityOperator: string
{
    case Equals    = '=';
    case GreaterThan = '>';
    case LessThan  = '<';
    case In        = 'IN';
    case NotIn     = 'NOT IN';

    public function label(): string
    {
        return match ($this) {
            self::Equals      => 'Bằng',
            self::GreaterThan => 'Lớn hơn',
            self::LessThan    => 'Nhỏ hơn',
            self::In          => 'Thuộc danh sách',
            self::NotIn       => 'Không thuộc danh sách',
        };
    }
}
