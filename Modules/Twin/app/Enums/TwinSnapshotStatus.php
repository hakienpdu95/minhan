<?php

namespace Modules\Twin\Enums;

enum TwinSnapshotStatus: string
{
    case Active     = 'active';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Active     => 'Hiện hành',
            self::Superseded => 'Đã thay thế',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active     => 'badge-success',
            self::Superseded => 'badge-ghost',
        };
    }
}
