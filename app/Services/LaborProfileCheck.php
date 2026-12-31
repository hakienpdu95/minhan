<?php

namespace App\Services;

use App\Enums\EmploymentStatus;
use App\Models\LaborProfile;
use App\Models\ReportingPeriod;

/** Hồ sơ đã đủ để tính vào số tổng hợp chưa, và có gì bất thường. Dùng chung cho màn hình và xác nhận hàng loạt. */
class LaborProfileCheck
{
    /** @return list<string> tên trường bắt buộc còn trống */
    public function missing(LaborProfile $profile): array
    {
        $works    = $profile->employment_status === EmploymentStatus::Employed;
        $required = [
            'birth_year', 'gender', 'employment_status', 'ward_code', 'qualification_level',
            ...($works || $profile->employment_status === EmploymentStatus::Unemployed ? ['job_category_id'] : []),
            ...($works ? ['formality'] : []),
            ...($profile->isUncertified() ? ['is_skilled_uncertified'] : []),
            ...($profile->is_skilled_uncertified ? ['trade_experience_years'] : []),
        ];

        return array_values(array_filter($required, fn (string $field) => $profile->{$field} === null));
    }

    /** @return list<string> điều bất thường, người xác nhận phải tự xem */
    public function warnings(LaborProfile $profile, ReportingPeriod $period): array
    {
        $age   = $profile->birth_year === null ? null : $period->ends_on->year - $profile->birth_year;
        $years = $profile->trade_experience_years;

        return array_values(array_filter([
            $age !== null && $age < 15 ? "Mới {$age} tuổi" : null,
            $age !== null && $age > 90 ? "Đã {$age} tuổi" : null,
            $age !== null && $years !== null && $age - $years < 15 ? "Làm nghề {$years} năm thì bắt đầu trước 15 tuổi" : null,
            $profile->is_skilled_uncertified && $years === 0 ? 'Ghi có tay nghề nhưng chưa làm nghề năm nào' : null,
        ]));
    }

    public function isClean(LaborProfile $profile, ReportingPeriod $period): bool
    {
        return $this->missing($profile) === [] && $this->warnings($profile, $period) === [];
    }
}
