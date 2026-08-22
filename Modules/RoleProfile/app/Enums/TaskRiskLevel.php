<?php

namespace Modules\RoleProfile\Enums;

enum TaskRiskLevel: string
{
    case Low    = 'low';
    case Medium = 'medium';
    case High   = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low    => 'Thấp',
            self::Medium => 'Trung bình',
            self::High   => 'Cao',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Low    => 'badge-ghost',
            self::Medium => 'badge-warning',
            self::High   => 'badge-error',
        };
    }
}
