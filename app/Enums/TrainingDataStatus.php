<?php

namespace App\Enums;

enum TrainingDataStatus: string
{
    case Pending   = 'cho_xac_nhan';
    case Confirmed = 'da_xac_nhan';

    public function label(): string
    {
        return match ($this) {
            self::Pending   => 'Chờ xác nhận',
            self::Confirmed => 'Đã xác nhận',
        };
    }

    public function badgeClass(): string
    {
        return $this === self::Confirmed ? 'badge-success' : 'badge-warning';
    }
}
