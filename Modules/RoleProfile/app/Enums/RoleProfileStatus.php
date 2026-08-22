<?php

namespace Modules\RoleProfile\Enums;

enum RoleProfileStatus: string
{
    case Draft   = 'draft';
    case Active  = 'active';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::Draft   => 'Bản nháp',
            self::Active  => 'Đang hiệu lực',
            self::Retired => 'Đã thu hồi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft   => 'badge-ghost',
            self::Active  => 'badge-success',
            self::Retired => 'badge-error',
        };
    }
}
