<?php

namespace Modules\Person\Enums;

/** SRS-01 §9: Draft -> Scheduled -> Active -> Ended/Cancelled. */
enum AssignmentStatus: string
{
    case Draft     = 'draft';
    case Scheduled = 'scheduled';
    case Active    = 'active';
    case Ended     = 'ended';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft     => 'Bản nháp',
            self::Scheduled => 'Đã lên lịch',
            self::Active    => 'Đang hiệu lực',
            self::Ended     => 'Đã kết thúc',
            self::Cancelled => 'Đã hủy',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft     => 'badge-ghost',
            self::Scheduled => 'badge-info',
            self::Active    => 'badge-success',
            self::Ended     => 'badge-neutral',
            self::Cancelled => 'badge-error',
        };
    }
}
