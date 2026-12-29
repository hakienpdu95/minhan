<?php

namespace Modules\GapAnalysis\Enums;

enum DevelopmentPlanStatus: string
{
    case Draft      = 'draft';
    case Approved   = 'approved';
    case InProgress = 'in_progress';
    case Completed  = 'completed';
    case Cancelled  = 'cancelled';

    /** Còn hiệu lực. Mỗi người chỉ có một kế hoạch như vậy cho một vị trí. */
    public const OPEN = [self::Draft, self::Approved, self::InProgress];

    public function isOpen(): bool
    {
        return in_array($this, self::OPEN, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft      => 'Bản nháp',
            self::Approved   => 'Đã duyệt',
            self::InProgress => 'Đang thực hiện',
            self::Completed  => 'Đã kết thúc',
            self::Cancelled  => 'Đã hủy',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft      => 'badge-warning',
            self::Approved, self::InProgress => 'badge-info',
            self::Completed  => 'badge-success',
            self::Cancelled  => 'badge-ghost',
        };
    }
}
