<?php
namespace App\Enums;

use App\Support\Wording;

enum RoleEnum: string
{
    case Individual     = 'individual';
    case OrgManager     = 'org_manager';
    case TrainingCenter = 'training_center';
    case Assessor       = 'assessor';
    case BusinessAdmin  = 'business_admin';
    case SystemAdmin    = 'system_admin';
    case Regulator      = 'regulator';
    case AiAgent        = 'ai_agent';
    case WardOfficer     = 'ward_officer';
    case ZoneManager     = 'zone_manager';
    case LaborDepartment = 'labor_department';

    public function label(): string
    {
        return match($this) {
            self::Individual     => 'Cá nhân',
            self::OrgManager     => 'Quản lý đơn vị/Doanh nghiệp',
            self::TrainingCenter => 'Cơ sở đào tạo',
            self::Assessor       => 'Chuyên gia/Đánh giá viên',
            self::BusinessAdmin  => 'Quản trị nghiệp vụ',
            self::SystemAdmin    => 'Quản trị hệ thống',
            self::Regulator      => 'Cơ quan quản lý/Quan sát',
            self::AiAgent        => 'Dịch vụ AI',
            self::WardOfficer     => Wording::areaOfficer(),
            self::ZoneManager     => 'Ban quản lý khu công nghiệp',
            self::LaborDepartment => Wording::reviewer(),
        };
    }

    public function badgeClass(): string
    {
        return match($this) {
            self::Individual     => 'badge-ghost',
            self::OrgManager     => 'badge-info',
            self::TrainingCenter => 'badge-accent',
            self::Assessor       => 'badge-warning',
            self::BusinessAdmin  => 'badge-primary',
            self::SystemAdmin    => 'badge-error',
            self::Regulator      => 'badge-neutral',
            self::AiAgent        => 'badge-secondary',
            self::WardOfficer, self::ZoneManager, self::LaborDepartment => 'badge-neutral',
        };
    }

    public function requiresOrganization(): bool
    {
        return ! in_array($this, [self::Individual, self::SystemAdmin], true);
    }

    /** Vai trò nhìn thấy dữ liệu ngoài một tổ chức hoặc dữ liệu cá nhân: chỉ quản trị hệ thống được gán. */
    public function assignableBySystemAdminOnly(): bool
    {
        return in_array($this, [
            self::BusinessAdmin, self::SystemAdmin, self::Regulator, self::WardOfficer, self::ZoneManager, self::LaborDepartment,
        ], true);
    }

    /** Vai trò kiêm được với nhau trong cùng một đơn vị. Vai theo địa bàn, giám sát, quản trị hệ thống và dịch vụ AI phải đứng riêng. */
    public function isCombinable(): bool
    {
        return in_array($this, self::combinable(), true);
    }

    /** @return list<self> */
    public static function combinable(): array
    {
        return [self::Individual, self::OrgManager, self::TrainingCenter, self::Assessor, self::BusinessAdmin];
    }

    public function visibleModules(): array
    {
        return match($this) {
            self::Individual     => ['dashboard'],
            self::OrgManager     => ['dashboard', 'organization', 'users'],
            self::TrainingCenter => ['dashboard'],
            self::Assessor       => ['dashboard'],
            self::BusinessAdmin  => ['dashboard', 'users'],
            self::SystemAdmin    => ['dashboard', 'organization', 'users', 'activity_log'],
            self::Regulator      => ['dashboard'],
            self::AiAgent        => ['dashboard'],
            self::WardOfficer, self::ZoneManager, self::LaborDepartment => ['dashboard'],
        };
    }

    public static function moduleLabel(string $key): string
    {
        return match ($key) {
            'dashboard'    => 'Trang chủ',
            'organization' => 'Tổ chức',
            'users'        => 'Tài khoản',
            'activity_log' => 'Nhật ký hoạt động',
            default        => $key,
        };
    }
}
