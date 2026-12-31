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

    /** Quy tắc duy nhất so kết quả với yêu cầu vị trí; RunGapAnalysisAction (bản tổng hợp) và màn hình Bản sao số cùng dùng. $level: 0 = chưa đạt L1, null = chưa chấm được. */
    public static function classify(bool $invalidated, ?int $level, int $minLevel, int $targetLevel): self
    {
        return match (true) {
            $invalidated           => self::Expired,
            $level === null        => self::InsufficientData,
            $level >= $targetLevel => self::Met,
            $level >= $minLevel    => self::NeedsReinforcement,
            default                => self::Unmet,
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Met                => 'Cấp hiện có bằng hoặc cao hơn cấp vị trí yêu cầu.',
            self::NeedsReinforcement => 'Đã đạt mức tối thiểu nhưng còn dưới cấp vị trí yêu cầu.',
            self::Unmet              => 'Còn dưới mức tối thiểu của vị trí.',
            self::InsufficientData   => 'Đã đưa vào đánh giá nhưng chưa đủ căn cứ để xếp cấp.',
            self::Expired            => 'Minh chứng dùng để chấm đã bị thu hồi, hết hạn hoặc bác bỏ. Cần chấm lại.',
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
