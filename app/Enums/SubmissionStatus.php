<?php

namespace App\Enums;

enum SubmissionStatus: string
{
    case Submitted = 'submitted';
    case Returned  = 'returned';
    case Accepted  = 'accepted';

    /** Đang nộp hoặc đã nhận thì đơn vị không sửa được phần của mình. */
    public const LOCKING = [self::Submitted, self::Accepted];

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Đã nộp, chờ nhận',
            self::Returned  => 'Cần sửa, nộp lại',
            self::Accepted  => 'Đã nhận',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Submitted => 'badge-info',
            self::Returned  => 'badge-warning',
            self::Accepted  => 'badge-success',
        };
    }
}
