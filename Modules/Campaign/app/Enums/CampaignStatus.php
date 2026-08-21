<?php

namespace Modules\Campaign\Enums;

enum CampaignStatus: string
{
    case Draft     = 'draft';
    case Active    = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft     => 'Bản nháp',
            self::Active    => 'Đang chạy',
            self::Completed => 'Đã hoàn thành',
            self::Cancelled => 'Đã hủy',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft     => 'badge-ghost',
            self::Active    => 'badge-success',
            self::Completed => 'badge-info',
            self::Cancelled => 'badge-error',
        };
    }
}
