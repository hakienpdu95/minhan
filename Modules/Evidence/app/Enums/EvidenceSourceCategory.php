<?php

namespace Modules\Evidence\Enums;

enum EvidenceSourceCategory: string
{
    case SelfDeclared = 'self_declared';
    case OrganizationProvided = 'organization_provided';
    case SystemGenerated = 'system_generated';

    public function label(): string
    {
        return match ($this) {
            self::SelfDeclared => 'Cá nhân tự khai',
            self::OrganizationProvided => 'Tổ chức cung cấp',
            self::SystemGenerated => 'Hệ thống sinh ra',
        };
    }
}
