<?php

namespace Modules\Evidence\Enums;

enum EvidenceSourceCategory: string
{
    case SelfDeclared = 'self_declared';
    case OrganizationProvided = 'organization_provided';
    case SystemGenerated = 'system_generated';

    public function label(): string
    {
        return match ($this) {
            self::SelfDeclared => 'Cá nhân tự khai',
            self::OrganizationProvided => 'Tổ chức cung cấp',
            self::SystemGenerated => 'Hệ thống sinh ra',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::SelfDeclared => 'Tự làm hoặc tự viết, chưa có tổ chức nào xác nhận.',
            self::OrganizationProvided => 'Do một tổ chức cấp hoặc xác nhận: có chữ ký, dấu hoặc mã tra cứu.',
            self::SystemGenerated => 'Do phần mềm ghi nhận, không do người nộp khai.',
        };
    }

    /** Người nộp tự chọn được. "Hệ thống sinh ra" chỉ dành cho dữ liệu máy ghi, người nộp không tự nhận. @return list<self> */
    public static function forSubmitter(): array
    {
        return [self::SelfDeclared, self::OrganizationProvided];
    }
}
