<?php

namespace Modules\DecisionLog\Enums;

/** GAP_ANALYSIS_v1.0.md §2.2 — giảm tải nhận thức khi đọc 34 mục Open Decision Register. */
enum PriorityBand: string
{
    case Sprint0     = 'sprint_0';
    case Phase1      = 'phase_1';
    case Phase2      = 'phase_2';
    case BeforePilot = 'before_pilot';
    case SauCore     = 'sau_core';

    public function label(): string
    {
        return match ($this) {
            self::Sprint0     => 'Sprint-0',
            self::Phase1      => 'Phase-1',
            self::Phase2      => 'Phase-2',
            self::BeforePilot => 'Before-pilot',
            self::SauCore     => 'Sau-core',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Sprint0     => 'badge-error',
            self::Phase1      => 'badge-warning',
            self::Phase2      => 'badge-info',
            self::BeforePilot => 'badge-secondary',
            self::SauCore     => 'badge-ghost',
        };
    }
}
