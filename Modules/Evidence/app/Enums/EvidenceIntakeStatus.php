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
            self::Unchecked => 'Chờ quét',
            self::FormatChecked => 'Đúng định dạng',
            self::Quarantined => 'Đang cách ly',
            self::RejectedMalware => 'Từ chối: sai định dạng hoặc có mã độc',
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
