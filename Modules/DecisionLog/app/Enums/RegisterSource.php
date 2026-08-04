<?php

namespace Modules\DecisionLog\Enums;

/** 3 bảng con của Open Decision Register — GAP_ANALYSIS_v1.0.md §2.2.1/2.2.2/2.2.3. */
enum RegisterSource: string
{
    case System = 'system'; // §2.2.1 — Technical System Description §21 (OPEN-01..08)
    case Iam    = 'iam';    // §2.2.2 — SRS-01 §20 (OPEN-IAM-01..12)
    case Comp   = 'comp';   // §2.2.3 — SRS-02 §20 (OPEN-COMP-01..15)

    public function label(): string
    {
        return match ($this) {
            self::System => 'Hệ thống',
            self::Iam    => 'Identity & Organization',
            self::Comp   => 'Competency / Framework',
        };
    }
}
