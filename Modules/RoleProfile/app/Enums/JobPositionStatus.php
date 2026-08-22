<?php

namespace Modules\RoleProfile\Enums;

enum JobPositionStatus: string
{
    case Active   = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active   => 'Đang sử dụng',
            self::Inactive => 'Ngừng sử dụng',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active   => 'badge-success',
            self::Inactive => 'badge-ghost',
        };
    }
}
