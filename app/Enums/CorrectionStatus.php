<?php

namespace App\Enums;

enum CorrectionStatus: string
{
    case Draft    = 'nhap';
    case Pending  = 'cho_duyet';
    case Approved = 'da_duyet';

    public function label(): string
    {
        return match ($this) {
            self::Draft    => 'Đang lập',
            self::Pending  => 'Chờ duyệt',
            self::Approved => 'Đã duyệt',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft    => 'badge-ghost',
            self::Pending  => 'badge-info',
            self::Approved => 'badge-success',
        };
    }
}
