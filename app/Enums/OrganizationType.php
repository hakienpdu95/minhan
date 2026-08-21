<?php

namespace App\Enums;

enum OrganizationType: string
{
    case Enterprise     = 'enterprise';
    case TrainingCenter = 'training_center';
    case Authority      = 'authority';
    case SystemAdmin    = 'system_admin';

    public function label(): string
    {
        return match ($this) {
            self::Enterprise     => 'Doanh nghiệp',
            self::TrainingCenter => 'Cơ sở đào tạo',
            self::Authority      => 'Cơ quan quản lý',
            self::SystemAdmin    => 'Tổ chức hệ thống',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Enterprise     => 'badge-primary',
            self::TrainingCenter => 'badge-info',
            self::Authority      => 'badge-warning',
            self::SystemAdmin    => 'badge-neutral',
        };
    }
}
