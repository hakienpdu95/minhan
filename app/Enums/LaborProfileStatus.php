<?php

namespace App\Enums;

enum LaborProfileStatus: string
{
    case Pending   = 'cho_xac_nhan';
    case Confirmed = 'da_xac_nhan';

    public function label(): string
    {
        return $this === self::Pending ? 'Chờ xác nhận' : 'Đã xác nhận';
    }

    public function badgeClass(): string
    {
        return $this === self::Pending ? 'badge-warning' : 'badge-success';
    }
}
