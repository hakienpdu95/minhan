<?php

namespace Modules\RoleProfile\Enums;

enum TaskComplexityLevel: string
{
    case Low    = 'low';
    case Medium = 'medium';
    case High   = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low    => 'Đơn giản',
            self::Medium => 'Trung bình',
            self::High   => 'Phức tạp',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Low    => 'badge-ghost',
            self::Medium => 'badge-info',
            self::High   => 'badge-warning',
        };
    }
}
