<?php

namespace Modules\RoleProfile\Enums;

enum IssueStatus: string
{
    case Open    = 'open';
    case Kept    = 'kept';
    case Changed = 'changed';

    public function label(): string
    {
        return match ($this) {
            self::Open    => 'Chờ xử lý',
            self::Kept    => 'Giữ nguyên văn',
            self::Changed => 'Đã sửa',
        };
    }
}
