<?php

namespace App\Enums;

/** Giá trị của phân loại AreaClassificationType::UrbanRural. */
enum AreaType: string
{
    case Urban = 'urban';
    case Rural = 'rural';

    public function label(): string
    {
        return $this === self::Urban ? 'Thành thị' : 'Nông thôn';
    }
}
