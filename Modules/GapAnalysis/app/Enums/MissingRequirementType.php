<?php

namespace Modules\GapAnalysis\Enums;

enum MissingRequirementType: string
{
    case FailedCriterion = 'failed_criterion';
    case MissingEvidence = 'missing_evidence';
    case ExpiredEvidence = 'expired_evidence';

    public function label(): string
    {
        return match ($this) {
            self::FailedCriterion => 'Chưa đạt tiêu chí',
            self::MissingEvidence => 'Thiếu minh chứng',
            self::ExpiredEvidence => 'Minh chứng hết hạn',
        };
    }
}
