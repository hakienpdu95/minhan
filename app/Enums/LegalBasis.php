<?php

namespace App\Enums;

enum LegalBasis: string
{
    case Consent   = 'consent';
    case Statutory = 'statutory';

    public function label(): string
    {
        return match ($this) {
            self::Consent   => 'Chủ thể dữ liệu đồng ý',
            self::Statutory => 'Theo quy định pháp luật',
        };
    }
}
