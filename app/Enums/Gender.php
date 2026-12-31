<?php

namespace App\Enums;

enum Gender: string
{
    case Male        = 'male';
    case Female      = 'female';
    case Undisclosed = 'undisclosed';

    public function label(): string
    {
        return match ($this) {
            self::Male        => 'Nam',
            self::Female      => 'Nữ',
            self::Undisclosed => 'Không muốn nêu',
        };
    }
}
