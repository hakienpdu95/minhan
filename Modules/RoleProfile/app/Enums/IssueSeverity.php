<?php

namespace Modules\RoleProfile\Enums;

enum IssueSeverity: string
{
    case High   = 'high';
    case Medium = 'medium';
    case Low    = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High   => 'Cao',
            self::Medium => 'Trung bình',
            self::Low    => 'Thấp',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::High   => 'badge-error',
            self::Medium => 'badge-warning',
            self::Low    => 'badge-ghost',
        };
    }
}
