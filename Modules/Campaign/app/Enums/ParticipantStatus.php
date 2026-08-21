<?php

namespace Modules\Campaign\Enums;

enum ParticipantStatus: string
{
    case Invited   = 'invited';
    case Accepted  = 'accepted';
    case Active    = 'active';
    case Withdrawn = 'withdrawn';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Invited   => 'Đã mời',
            self::Accepted  => 'Đã chấp nhận',
            self::Active    => 'Đang tham gia',
            self::Withdrawn => 'Đã rút lui',
            self::Completed => 'Đã hoàn thành',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Invited   => 'badge-ghost',
            self::Accepted  => 'badge-info',
            self::Active    => 'badge-success',
            self::Withdrawn => 'badge-error',
            self::Completed => 'badge-primary',
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Invited   => in_array($target, [self::Accepted, self::Withdrawn], true),
            self::Accepted  => in_array($target, [self::Active, self::Withdrawn], true),
            self::Active    => in_array($target, [self::Completed, self::Withdrawn], true),
            self::Withdrawn => false,
            self::Completed => false,
        };
    }
}
