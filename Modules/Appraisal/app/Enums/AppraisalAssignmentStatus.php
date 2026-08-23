<?php

namespace Modules\Appraisal\Enums;

enum AppraisalAssignmentStatus: string
{
    case Pending    = 'pending';
    case InProgress = 'in_progress';
    case Submitted  = 'submitted';
    case Overdue    = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::Pending    => 'Chưa bắt đầu',
            self::InProgress => 'Đang chấm',
            self::Submitted  => 'Đã nộp',
            self::Overdue    => 'Quá hạn',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending    => 'badge-ghost',
            self::InProgress => 'badge-info',
            self::Submitted  => 'badge-success',
            self::Overdue    => 'badge-error',
        };
    }
}
