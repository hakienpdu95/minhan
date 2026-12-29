<?php

namespace App\Enums;

enum IndustrialZoneType: string
{
    case EconomicZone      = 'economic_zone';
    case IndustrialPark    = 'industrial_park';
    case IndustrialCluster = 'industrial_cluster';

    public function label(): string
    {
        return match ($this) {
            self::EconomicZone      => 'Khu kinh tế',
            self::IndustrialPark    => 'Khu công nghiệp',
            self::IndustrialCluster => 'Cụm công nghiệp',
        };
    }
}
