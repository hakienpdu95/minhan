<?php

namespace Modules\Evidence\Enums;

enum EvidenceScanResult: string
{
    case Pending = 'pending';
    case Clean = 'clean';
    case Infected = 'infected';
    case Error = 'error';
    case SkippedInPhase0 = 'skipped_in_phase_0';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Đang chờ quét',
            self::Clean => 'Sạch',
            self::Infected => 'Nhiễm mã độc',
            self::Error => 'Lỗi khi quét',
            self::SkippedInPhase0 => 'Chưa quét mã độc (Phase 0)',
        };
    }
}
