<?php

namespace Modules\Appraisal\Enums;

enum AssessmentMethod: string
{
    case Self    = 'self';
    case Manager = 'manager';
    case Expert  = 'expert';

    public function label(): string
    {
        return match ($this) {
            self::Self    => 'Tự đánh giá',
            self::Manager => 'Quản lý đánh giá',
            self::Expert  => 'Chuyên gia thẩm định',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Self    => 'badge-ghost',
            self::Manager => 'badge-info',
            self::Expert  => 'badge-warning',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Self    => 'Người được đánh giá tự chấm, để so với cách nhìn của quản lý.',
            self::Manager => 'Người trực tiếp giao việc, thấy công việc hằng ngày.',
            self::Expert  => 'Người có chuyên môn, xem xét minh chứng độc lập với quản lý.',
        };
    }
}
