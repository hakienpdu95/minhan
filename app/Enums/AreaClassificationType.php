<?php

namespace App\Enums;

enum AreaClassificationType: string
{
    case EthnicZone   = 'ethnic_zone';
    case Mountainous  = 'mountainous';
    case GrowthRegion = 'growth_region';
    case PriorityArea = 'priority_area';

    /** Các giá trị được phép; null = tự do. */
    public function allowedValues(): ?array
    {
        return match ($this) {
            self::EthnicZone  => ['I', 'II', 'III'],
            self::Mountainous => ['yes'],
            default           => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::EthnicZone   => 'Xã khu vực vùng đồng bào dân tộc thiểu số',
            self::Mountainous  => 'Miền núi',
            self::GrowthRegion => 'Vùng động lực',
            self::PriorityArea => 'Địa bàn ưu tiên',
        };
    }
}
