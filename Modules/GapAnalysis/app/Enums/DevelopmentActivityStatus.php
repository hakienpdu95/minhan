<?php

namespace Modules\GapAnalysis\Enums;

enum DevelopmentActivityStatus: string
{
    case Planned    = 'planned';
    case InProgress = 'in_progress';
    case Completed  = 'completed';
    case Cancelled  = 'cancelled';

    /** @return list<self> các trạng thái được chuyển tới */
    public function next(): array
    {
        return match ($this) {
            self::Planned    => [self::InProgress, self::Cancelled],
            self::InProgress => [self::Completed, self::Cancelled],
            default          => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Planned    => 'Chưa bắt đầu',
            self::InProgress => 'Đang học',
            self::Completed  => 'Đã xong',
            self::Cancelled  => 'Đã hủy',
        };
    }

    /** Nhãn nút chuyển sang trạng thái này. */
    public function action(): string
    {
        return match ($this) {
            self::Planned    => 'Đặt lại',
            self::InProgress => 'Bắt đầu',
            self::Completed  => 'Đã xong',
            self::Cancelled  => 'Hủy',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Planned    => 'badge-ghost',
            self::InProgress => 'badge-info',
            self::Completed  => 'badge-success',
            self::Cancelled  => 'badge-ghost',
        };
    }
}
