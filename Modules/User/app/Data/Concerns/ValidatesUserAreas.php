<?php

namespace Modules\User\Data\Concerns;

use App\Enums\RoleEnum;
use Illuminate\Validation\Rule;

/** Vai trò làm việc theo địa bàn thì phải được gán địa bàn ngay khi tạo hoặc sửa tài khoản. */
trait ValidatesUserAreas
{
    protected static function areaRules(): array
    {
        return [
            'ward_codes'   => ['array', 'required_if:system_role,' . RoleEnum::WardOfficer->value],
            'ward_codes.*' => ['string', 'distinct', Rule::exists('wards', 'ward_code')->where('province_code', config('reporting.province_code'))->where('is_active', true)],
            'zone_ids'     => ['array', 'required_if:system_role,' . RoleEnum::ZoneManager->value],
            'zone_ids.*'   => ['uuid', 'distinct', Rule::exists('industrial_zones', 'id')->where('province_code', config('reporting.province_code'))->where('is_active', true)],
        ];
    }

    protected static function areaMessages(): array
    {
        return [
            'ward_codes.required_if' => 'Chọn ít nhất một xã cho cán bộ xã.',
            'ward_codes.*.exists'    => 'Xã không có trong danh mục đang dùng của tỉnh.',
            'zone_ids.required_if'   => 'Chọn ít nhất một khu công nghiệp cho cán bộ ban quản lý.',
            'zone_ids.*.exists'      => 'Khu công nghiệp không có trong danh mục đang dùng của tỉnh.',
        ];
    }
}
