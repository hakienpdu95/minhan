<?php

namespace App\Enums;

enum ConsentPurpose: string
{
    case LaborStatistics     = 'labor_statistics';
    case CompetencyTwin      = 'competency_twin';
    case RecruitmentMatching = 'recruitment_matching';

    public function label(): string
    {
        return match ($this) {
            self::LaborStatistics     => 'Thống kê, dự báo nguồn nhân lực',
            self::CompetencyTwin      => 'Bản sao số năng lực',
            self::RecruitmentMatching => 'Kết nối việc làm',
        };
    }

    /** Các mục đích có mẫu phiếu giấy. @return list<self> */
    public static function onPaper(): array
    {
        return [self::LaborStatistics, self::CompetencyTwin];
    }

    /** Nhóm dữ liệu có trên phiếu của mục đích này. @return list<DataCategory> */
    public function categories(): array
    {
        return match ($this) {
            self::CompetencyTwin => [DataCategory::Competency],
            default              => [DataCategory::NationalId, DataCategory::LaborProfile, DataCategory::Ethnicity, DataCategory::Disability],
        };
    }

    public function policyVersion(): string
    {
        return config($this === self::CompetencyTwin ? 'identity.twin_consent_policy_version' : 'identity.consent_policy_version');
    }
}
