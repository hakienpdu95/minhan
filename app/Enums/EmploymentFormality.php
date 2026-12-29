<?php

namespace App\Enums;

enum EmploymentFormality: string
{
    case Formal   = 'formal';
    case Informal = 'informal';

    public function label(): string
    {
        return match ($this) {
            self::Formal   => 'Chính thức',
            self::Informal => 'Phi chính thức',
        };
    }
}
