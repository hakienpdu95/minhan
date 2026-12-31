<?php

namespace App\Enums;

/** Luồng số liệu mà một đơn vị nộp trong kỳ. */
enum SubmissionStream: string
{
    case Labor    = 'labor';
    case Demands  = 'demands';
    case Training = 'training';

    public function label(): string
    {
        return match ($this) {
            self::Labor    => 'Hồ sơ lao động',
            self::Demands  => 'Nhu cầu tuyển dụng',
            self::Training => 'Dữ liệu đào tạo',
        };
    }

    public function noun(): string
    {
        return mb_strtolower($this->label());
    }

    /** Quyền của người nộp. */
    public function submitPermission(): PermissionEnum
    {
        return match ($this) {
            self::Labor    => PermissionEnum::LABOR_MANAGE,
            self::Demands  => PermissionEnum::DEMAND_MANAGE,
            self::Training => PermissionEnum::TRAINING_DATA_MANAGE,
        };
    }

    /** Quyền của người nhận hoặc trả lại. */
    public function reviewPermission(): PermissionEnum
    {
        return match ($this) {
            self::Labor    => PermissionEnum::REPORTING_PERIOD_SUBMIT,
            self::Demands  => PermissionEnum::DEMAND_CONFIRM,
            self::Training => PermissionEnum::TRAINING_DATA_CONFIRM,
        };
    }
}
