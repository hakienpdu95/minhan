<?php

namespace Modules\Evidence\Enums;

enum EvidenceCriterionMappingSource: string
{
    case Manual = 'manual';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Người dùng tự map',
            self::System => 'Hệ thống đề xuất',
        };
    }
}
