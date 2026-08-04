<?php

namespace Modules\Person\Enums;

enum InvitationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Expired  = 'expired';
    case Revoked  = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Pending  => 'Đang chờ',
            self::Accepted => 'Đã chấp nhận',
            self::Expired  => 'Đã hết hạn',
            self::Revoked  => 'Đã thu hồi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending  => 'badge-info',
            self::Accepted => 'badge-success',
            self::Expired  => 'badge-neutral',
            self::Revoked  => 'badge-error',
        };
    }
}
