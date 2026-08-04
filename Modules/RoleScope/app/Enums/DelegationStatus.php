<?php

namespace Modules\RoleScope\Enums;

/** SRS-01 §9: Draft -> Pending -> Scheduled -> Active -> Revoked/Expired. */
enum DelegationStatus: string
{
    case Scheduled = 'scheduled';
    case Active    = 'active';
    case Revoked   = 'revoked';
    case Expired   = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Đã lên lịch',
            self::Active    => 'Đang hiệu lực',
            self::Revoked   => 'Đã thu hồi',
            self::Expired   => 'Đã hết hạn',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Scheduled => 'badge-info',
            self::Active    => 'badge-success',
            self::Revoked   => 'badge-error',
            self::Expired   => 'badge-neutral',
        };
    }
}
