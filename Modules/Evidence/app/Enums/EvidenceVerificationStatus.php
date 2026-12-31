<?php

namespace Modules\Evidence\Enums;

enum EvidenceVerificationStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case PartiallyVerified = 'partially_verified';
    case Rejected = 'rejected';
    case Revoked = 'revoked';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ xác minh',
            self::Verified => 'Đã xác minh toàn phần',
            self::PartiallyVerified => 'Đã xác minh một phần',
            self::Rejected => 'Từ chối',
            self::Revoked => 'Đã thu hồi',
            self::Expired => 'Đã hết hiệu lực',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'badge-warning',
            self::Verified => 'badge-success',
            self::PartiallyVerified => 'badge-info',
            self::Rejected, self::Revoked, self::Expired => 'badge-error',
        };
    }

    /** Chủ minh chứng còn thu hồi được: chưa bị từ chối, thu hồi hay hết hạn. */
    public function isWithdrawable(): bool
    {
        return in_array($this, [self::Pending, self::Verified, self::PartiallyVerified], true);
    }

    public function requiresReason(): bool
    {
        return match ($this) {
            self::Rejected, self::Revoked => true,
            default => false,
        };
    }
}
