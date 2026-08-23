<?php

namespace Modules\Twin\Enums;

enum TwinStateNodeStatus: string
{
    case Active = 'active';
    case Locked = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Đang hoạt động',
            self::Locked => 'Đã khóa',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'badge-success',
            self::Locked => 'badge-error',
        };
    }
}
