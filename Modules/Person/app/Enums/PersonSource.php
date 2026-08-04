<?php

namespace Modules\Person\Enums;

enum PersonSource: string
{
    case Manual             = 'manual';
    case Import             = 'import';
    case EmployeeMigration  = 'employee_migration';

    public function label(): string
    {
        return match ($this) {
            self::Manual            => 'Tạo thủ công',
            self::Import            => 'Import',
            self::EmployeeMigration => 'Migration từ Employee',
        };
    }
}
