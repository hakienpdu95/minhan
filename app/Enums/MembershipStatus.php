<?php

namespace App\Enums;

enum MembershipStatus: string
{
    case Active     = 'active';
    case Expired    = 'expired';
    case Terminated = 'terminated';

    public function label(): string
    {
        return match ($this) {
            self::Active     => 'Đang hiệu lực',
            self::Expired    => 'Hết hiệu lực',
            self::Terminated => 'Đã chấm dứt',
        };
    }
}
