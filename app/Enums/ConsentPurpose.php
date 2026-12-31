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
}
