<?php

namespace Modules\CompetencyFramework\Enums;

enum CompetencyFrameworkStatus: string
{
    case Draft     = 'draft';
    case InReview  = 'in_review';
    case Active    = 'active';
    case Retired   = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::Draft    => 'Bản nháp',
            self::InReview => 'Chờ duyệt',
            self::Active   => 'Đang hiệu lực',
            self::Retired  => 'Hết hiệu lực',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft    => 'badge-ghost',
            self::InReview => 'badge-warning',
            self::Active   => 'badge-success',
            self::Retired  => 'badge-error',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }
}
