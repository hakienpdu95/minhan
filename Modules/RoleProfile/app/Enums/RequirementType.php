<?php

namespace Modules\RoleProfile\Enums;

enum RequirementType: string
{
    case Education   = 'education';
    case Certificate = 'certificate';
    case Experience  = 'experience';
    case Other       = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Education   => 'Trình độ, chuyên ngành',
            self::Certificate => 'Chứng chỉ',
            self::Experience  => 'Kinh nghiệm',
            self::Other       => 'Điều kiện khác',
        };
    }

    /** Loại thông tin ứng viên khai được. @return list<self> */
    public static function declarable(): array
    {
        return [self::Education, self::Certificate, self::Experience];
    }
}
