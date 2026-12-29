<?php

namespace App\Enums;

enum RequirementOutcome: string
{
    case Met     = 'met';
    case Missing = 'missing';
    /** Dữ liệu không đủ để kết luận; người có trách nhiệm phải xem. */
    case Review  = 'review';

    public function label(): string
    {
        return match ($this) {
            self::Met     => 'Đạt',
            self::Missing => 'Thiếu',
            self::Review  => 'Cần người xem',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Met     => 'badge-success',
            self::Missing => 'badge-error',
            self::Review  => 'badge-warning',
        };
    }
}
