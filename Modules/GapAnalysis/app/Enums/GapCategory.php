<?php

namespace Modules\GapAnalysis\Enums;

enum GapCategory: string
{
    case Met                 = 'met';
    case NeedsReinforcement  = 'needs_reinforcement';
    case Unmet                = 'unmet';
    case InsufficientData      = 'insufficient_data';
    case Expired                = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Met                => 'Đã đáp ứng',
            self::NeedsReinforcement => 'Cần củng cố',
            self::Unmet               => 'Chưa đáp ứng',
            self::InsufficientData     => 'Chưa đủ dữ liệu',
            self::Expired                => 'Cần xác minh lại',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Met                => 'badge-success',
            self::NeedsReinforcement => 'badge-warning',
            self::Unmet               => 'badge-error',
            self::InsufficientData     => 'badge-neutral',
            self::Expired                => 'badge-error',
        };
    }
}
