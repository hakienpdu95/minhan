<?php

namespace Modules\RoleProfile\Enums;

enum RequirementLevel: string
{
    case Mandatory  = 'mandatory';
    case Preferred  = 'preferred';
    /** Đạt điều kiện này thì coi như đạt điều kiện gốc mà nó thay thế. */
    case Equivalent = 'equivalent';

    public function label(): string
    {
        return match ($this) {
            self::Mandatory  => 'Bắt buộc',
            self::Preferred  => 'Ưu tiên',
            self::Equivalent => 'Tương đương',
        };
    }
}
