<?php

namespace Modules\Person\Enums;

enum PersonStatus: string
{
    case Active         = 'active';
    case DuplicateReview = 'duplicate_review';
    case Archived        = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active          => 'Đang hoạt động',
            self::DuplicateReview => 'Nghi trùng — cần review',
            self::Archived        => 'Đã lưu trữ',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active          => 'badge-success',
            self::DuplicateReview => 'badge-warning',
            self::Archived        => 'badge-neutral',
        };
    }
}
