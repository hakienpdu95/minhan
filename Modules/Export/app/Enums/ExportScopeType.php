<?php

namespace Modules\Export\Enums;

enum ExportScopeType: string
{
    case Target  = 'target';
    case Project = 'project';

    public function label(): string
    {
        return match ($this) {
            self::Target  => 'Deployment Target',
            self::Project => 'Project',
        };
    }
}
