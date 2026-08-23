<?php

namespace Modules\GapAnalysis\Enums;

enum GapAnalysisStatus: string
{
    case Draft      = 'draft';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Draft      => 'Bản nháp',
            self::Superseded => 'Đã thay thế',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft      => 'badge-success',
            self::Superseded => 'badge-ghost',
        };
    }
}
