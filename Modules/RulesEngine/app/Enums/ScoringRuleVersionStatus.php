<?php

namespace Modules\RulesEngine\Enums;

enum ScoringRuleVersionStatus: string
{
    case Draft   = 'draft';
    case Review  = 'review';
    case Active  = 'active';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::Draft   => 'Bản nháp',
            self::Review  => 'Chờ duyệt',
            self::Active  => 'Đang hiệu lực',
            self::Retired => 'Đã thu hồi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft   => 'badge-ghost',
            self::Review  => 'badge-warning',
            self::Active  => 'badge-success',
            self::Retired => 'badge-error',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }
}
