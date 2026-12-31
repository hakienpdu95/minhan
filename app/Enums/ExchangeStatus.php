<?php

namespace App\Enums;

/** Trạng thái của đơn đặt hàng đào tạo: nháp → (duyệt nội bộ) → đã gửi → đã nhận → đang học → hoàn thành. Quá hạn chỉ tính khi hiển thị, không lưu. */
enum ExchangeStatus: string
{
    case Draft           = 'draft';
    case PendingApproval = 'pending_internal_approval';
    case Sent            = 'sent';
    case Accepted        = 'accepted';
    case InProgress      = 'in_progress';
    case Rejected        = 'rejected';
    case Cancelled       = 'cancelled';
    case Completed       = 'completed';

    /** Chưa ra khỏi đơn vị đặt hàng. */
    public const INTERNAL = [self::Draft, self::PendingApproval];

    /** Đang mở và đang giữ chỗ trong hạn mức. */
    public const OPEN = [self::PendingApproval, self::Sent, self::Accepted, self::InProgress];

    /** Cơ sở đào tạo đã nhận và chưa xong. */
    public const RUNNING = [self::Accepted, self::InProgress];

    /** Chiếm hạn mức khi đặt thêm. */
    public const HOLDING = [...self::OPEN, self::Completed];

    /** Tính vào số liệu toàn tỉnh: chỉ đơn đã gửi ra ngoài đơn vị. */
    public const COUNTED = [self::Sent, self::Accepted, self::InProgress, self::Completed];

    public function label(): string
    {
        return match ($this) {
            self::Draft           => 'Nháp',
            self::PendingApproval => 'Chờ duyệt nội bộ',
            self::Sent            => 'Chờ trả lời',
            self::Accepted        => 'Đã nhận',
            self::InProgress      => 'Đang học',
            self::Rejected        => 'Từ chối',
            self::Cancelled       => 'Đã hủy',
            self::Completed       => 'Hoàn thành',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Sent, self::PendingApproval  => 'badge-warning',
            self::Accepted, self::InProgress   => 'badge-info',
            self::Completed                    => 'badge-success',
            default                            => 'badge-ghost',
        };
    }
}
