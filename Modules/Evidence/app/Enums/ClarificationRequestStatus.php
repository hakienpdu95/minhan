<?php

namespace Modules\Evidence\Enums;

enum ClarificationRequestStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Đang chờ phản hồi',
            self::Answered => 'Đã có câu trả lời',
            self::Resolved => 'Đã xử lý xong',
            self::Closed => 'Đã đóng',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => 'badge-warning',
            self::Answered => 'badge-info',
            self::Resolved => 'badge-success',
            self::Closed => 'badge-ghost',
        };
    }
}
