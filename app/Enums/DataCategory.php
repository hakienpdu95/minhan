<?php

namespace App\Enums;

enum DataCategory: string
{
    case NationalId   = 'national_id';
    case LaborProfile = 'labor_profile';
    case Ethnicity    = 'ethnicity';
    case Disability   = 'disability';
    case Competency   = 'competency';

    public function label(): string
    {
        return match ($this) {
            self::NationalId   => 'Số định danh cá nhân',
            self::LaborProfile => 'Thông tin lao động, việc làm',
            self::Ethnicity    => 'Dân tộc',
            self::Disability   => 'Tình trạng khuyết tật',
            self::Competency   => 'Thông tin năng lực',
        };
    }
}
