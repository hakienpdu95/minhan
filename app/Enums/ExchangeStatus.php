<?php

namespace App\Enums;

/** Trạng thái của một yêu cầu giữa hai tổ chức: đơn đặt hàng đào tạo, đơn mượn thiết bị. */
enum ExchangeStatus: string
{
    case Pending   = 'cho_duyet';
    case Accepted  = 'da_nhan';
    case Rejected  = 'tu_choi';
    case Cancelled = 'da_huy';
    case Completed = 'hoan_thanh';

    /** Các trạng thái đang chiếm chỉ tiêu hoặc đã dùng chỉ tiêu. */
    public const COUNTED = [self::Pending, self::Accepted, self::Completed];

    public function label(): string
    {
        return match ($this) {
            self::Pending   => 'Chờ trả lời',
            self::Accepted  => 'Đã nhận',
            self::Rejected  => 'Từ chối',
            self::Cancelled => 'Đã hủy',
            self::Completed => 'Hoàn thành',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending   => 'badge-warning',
            self::Accepted  => 'badge-info',
            self::Completed => 'badge-success',
            default         => 'badge-ghost',
        };
    }
}
