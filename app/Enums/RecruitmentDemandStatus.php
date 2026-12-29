<?php

namespace App\Enums;

enum RecruitmentDemandStatus: string
{
    case Planned   = 'du_kien';
    case Confirmed = 'da_xac_nhan';
    case Cancelled = 'huy';

    public function label(): string
    {
        return match ($this) {
            self::Planned   => 'Dự kiến',
            self::Confirmed => 'Đã xác nhận',
            self::Cancelled => 'Đã hủy',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Planned   => 'badge-warning',
            self::Confirmed => 'badge-success',
            self::Cancelled => 'badge-ghost',
        };
    }
}
