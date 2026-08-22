<?php

namespace Modules\RulesEngine\Enums;

enum RuleTemplateCode: string
{
    case WeightedAverage = 'weighted_average';
    case SimpleAverage   = 'simple_average';

    public function label(): string
    {
        return match ($this) {
            self::WeightedAverage => 'Trung bình có trọng số',
            self::SimpleAverage   => 'Trung bình cộng',
        };
    }

    public function formulaDisplay(): string
    {
        return match ($this) {
            self::WeightedAverage => 'Điểm = Σ(Điểm minh chứng × w) / Σw',
            self::SimpleAverage   => 'Điểm = Σ(Điểm minh chứng) / Số lượng minh chứng',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::WeightedAverage => 'Mỗi minh chứng được nhân với trọng số (w) trước khi tính trung bình — trọng số càng cao, ảnh hưởng tới điểm cuối càng lớn.',
            self::SimpleAverage   => 'Trung bình cộng đơn giản — mọi minh chứng có trọng số ngang nhau, không cần khai báo thêm biến số.',
        };
    }

    public function requiredVariables(): array
    {
        return match ($this) {
            self::WeightedAverage => [
                'w' => ['name' => 'Trọng số ánh xạ', 'data_type' => 'decimal'],
                'c' => ['name' => 'Độ tin cậy minh chứng', 'data_type' => 'decimal'],
            ],
            self::SimpleAverage => [],
        };
    }

    public function requiredVariableCodes(): array
    {
        return array_keys($this->requiredVariables());
    }
}
