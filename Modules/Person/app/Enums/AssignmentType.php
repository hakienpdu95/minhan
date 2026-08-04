<?php

namespace Modules\Person\Enums;

enum AssignmentType: string
{
    case FullTime  = 'full_time';
    case PartTime  = 'part_time';
    case Contract  = 'contract';
    case Intern    = 'intern';

    public function label(): string
    {
        return match ($this) {
            self::FullTime => 'Toàn thời gian',
            self::PartTime => 'Bán thời gian',
            self::Contract => 'Hợp đồng',
            self::Intern   => 'Thực tập',
        };
    }
}
