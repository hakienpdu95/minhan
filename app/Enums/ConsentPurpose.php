<?php

namespace App\Enums;

enum ConsentPurpose: string
{
    case LaborStatistics = 'labor_statistics';

    public function label(): string
    {
        return 'Thống kê, dự báo nguồn nhân lực';
    }
}
