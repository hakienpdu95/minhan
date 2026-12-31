<?php

namespace App\Enums;

/** Kết quả học của một học viên, do đơn vị đặt hàng ghi. Không tự làm đổi cấp độ trong Bản sao số. */
enum ParticipantStatus: string
{
    case Enrolled   = 'enrolled';
    case Completed  = 'completed';
    case NotPassed  = 'not_passed';
    case DroppedOut = 'dropped_out';

    public function label(): string
    {
        return match ($this) {
            self::Enrolled   => 'Đang học',
            self::Completed  => 'Hoàn thành',
            self::NotPassed  => 'Không đạt',
            self::DroppedOut => 'Thôi học',
        };
    }
}
