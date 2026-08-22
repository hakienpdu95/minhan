<?php

namespace Modules\Evidence\Enums;

enum EvidenceCriterionMappingStatus: string
{
    case Draft = 'draft';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Nháp — chờ xác nhận',
            self::Confirmed => 'Đã xác nhận',
            self::Rejected => 'Đã bác bỏ',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'badge-warning',
            self::Confirmed => 'badge-success',
            self::Rejected => 'badge-error',
        };
    }
}
