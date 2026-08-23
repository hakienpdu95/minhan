<?php

namespace Modules\Appraisal\Enums;

enum AssessmentMethod: string
{
    case Self    = 'self';
    case Manager = 'manager';
    case Expert  = 'expert';

    public function label(): string
    {
        return match ($this) {
            self::Self    => 'Tự đánh giá',
            self::Manager => 'Quản lý đánh giá',
            self::Expert  => 'Chuyên gia thẩm định',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Self    => 'badge-ghost',
            self::Manager => 'badge-info',
            self::Expert  => 'badge-warning',
        };
    }
}
