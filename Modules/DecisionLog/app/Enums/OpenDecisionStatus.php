<?php

namespace Modules\DecisionLog\Enums;

enum OpenDecisionStatus: string
{
    case Open       = 'open';
    case Decided    = 'decided';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Open       => 'Chưa chốt',
            self::Decided    => 'Đã chốt',
            self::Superseded => 'Đã thay thế',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open       => 'badge-warning',
            self::Decided    => 'badge-success',
            self::Superseded => 'badge-ghost',
        };
    }
}
