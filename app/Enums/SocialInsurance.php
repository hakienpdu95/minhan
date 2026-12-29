<?php

namespace App\Enums;

enum SocialInsurance: string
{
    case None       = 'none';
    case Compulsory = 'compulsory';
    case Voluntary  = 'voluntary';

    public function label(): string
    {
        return match ($this) {
            self::None       => 'Không tham gia',
            self::Compulsory => 'BHXH bắt buộc',
            self::Voluntary  => 'BHXH tự nguyện',
        };
    }
}
