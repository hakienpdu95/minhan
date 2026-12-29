<?php

namespace App\Enums;

enum DataSourceType: string
{
    case Survey         = 'survey';
    case Administrative = 'administrative';
    case Statistics     = 'statistics';
    case Enterprise     = 'enterprise';
    case Document       = 'document';
    case Mock           = 'mock';

    public function label(): string
    {
        return match ($this) {
            self::Survey         => 'Điều tra',
            self::Administrative => 'Hồ sơ hành chính',
            self::Statistics     => 'Thống kê',
            self::Enterprise     => 'Doanh nghiệp báo cáo',
            self::Document       => 'Văn bản, đề án',
            self::Mock           => 'Giả lập để thử nghiệm',
        };
    }
}
