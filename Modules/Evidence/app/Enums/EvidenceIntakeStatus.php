<?php

namespace Modules\Evidence\Enums;

enum EvidenceIntakeStatus: string
{
    case Received = 'received';
    case Unchecked = 'unchecked';
    case FormatChecked = 'format_checked';
    case Quarantined = 'quarantined';
    case RejectedMalware = 'rejected_malware';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Đã tiếp nhận',
            self::Unchecked => 'Đang kiểm tra an toàn',
            self::FormatChecked => 'Đã xác thực an toàn',
            self::Quarantined => 'Đang cách ly',
            self::RejectedMalware => 'Từ chối / Lỗi định dạng',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Received, self::Unchecked, self::Quarantined => 'badge-warning',
            self::FormatChecked => 'badge-success',
            self::RejectedMalware => 'badge-error',
        };
    }

    public function isProcessing(): bool
    {
        return match ($this) {
            self::Received, self::Unchecked, self::Quarantined => true,
            self::FormatChecked, self::RejectedMalware => false,
        };
    }
}
