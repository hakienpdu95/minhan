<?php

namespace App\Enums;

/** Người lao động tự khai. Đề án chưa định nghĩa "kỹ năng số cơ bản" nên chưa dùng để tính chỉ tiêu. */
enum DigitalSkillLevel: string
{
    case None     = 'none';
    case Basic    = 'basic';
    case Advanced = 'advanced';

    public function label(): string
    {
        return match ($this) {
            self::None     => 'Chưa có',
            self::Basic    => 'Cơ bản',
            self::Advanced => 'Nâng cao',
        };
    }
}
