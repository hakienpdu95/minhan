<?php

namespace App\Enums;

enum ReportingPeriodStatus: string
{
    case Draft   = 'nhap';
    case Pending = 'cho_duyet';
    case Locked  = 'da_chot';

    public function label(): string
    {
        return match ($this) {
            self::Draft   => 'Đang nhập',
            self::Pending => 'Chờ duyệt',
            self::Locked  => 'Đã chốt',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft   => 'badge-info',
            self::Pending => 'badge-warning',
            self::Locked  => 'badge-success',
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Draft   => $next === self::Pending,
            self::Pending => in_array($next, [self::Draft, self::Locked], true),
            self::Locked  => false,
        };
    }
}
