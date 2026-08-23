<?php

namespace Modules\Appraisal\Enums;

enum AppraisalCycleStatus: string
{
    case Planning  = 'planning';
    case Active    = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planning  => 'Đang lên kế hoạch',
            self::Active    => 'Đang chạy',
            self::Completed => 'Đã hoàn thành',
            self::Cancelled => 'Đã hủy',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Planning  => 'badge-ghost',
            self::Active    => 'badge-success',
            self::Completed => 'badge-info',
            self::Cancelled => 'badge-error',
        };
    }
}
