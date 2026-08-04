<?php

namespace Modules\Position\Enums;

enum PositionStatus: string
{
    case Draft    = 'draft';
    case Active   = 'active';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft    => 'Bản nháp',
            self::Active   => 'Đang mở',
            self::Archived => 'Đã lưu trữ',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft    => 'badge-ghost',
            self::Active   => 'badge-success',
            self::Archived => 'badge-neutral',
        };
    }
}
