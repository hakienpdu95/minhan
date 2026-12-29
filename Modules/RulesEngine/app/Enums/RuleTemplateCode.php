<?php

namespace Modules\RulesEngine\Enums;

enum RuleTemplateCode: string
{
    case WeightedAverage = 'weighted_average';
    case SimpleAverage   = 'simple_average';

    /** Biến trọng số = tiền tố này + nguồn chấm (AssessmentMethod): w_self, w_manager, w_expert. */
    public const WEIGHT_PREFIX = 'w_';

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
            self::WeightedAverage => 'Điểm = Σ(Điểm trung bình của nguồn × w) / Σw',
            self::SimpleAverage   => 'Điểm = Σ(Điểm từng phiếu) / Số phiếu',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::WeightedAverage => 'Mỗi nguồn chấm (tự đánh giá, quản lý, chuyên gia) có một trọng số w. Nhiều người cùng nguồn thì lấy trung bình trước; nguồn chưa chấm thì không tính; w = 0 là chỉ ghi nhận, không tính vào điểm.',
            self::SimpleAverage   => 'Trung bình cộng đơn giản — mọi phiếu có trọng số ngang nhau, không cần khai báo thêm biến số.',
        };
    }

    public function requiredVariables(): array
    {
        return match ($this) {
            self::WeightedAverage => [
                'w_self'    => ['name' => 'Trọng số tự đánh giá', 'data_type' => 'decimal'],
                'w_manager' => ['name' => 'Trọng số quản lý đánh giá', 'data_type' => 'decimal'],
                'w_expert'  => ['name' => 'Trọng số chuyên gia thẩm định', 'data_type' => 'decimal'],
            ],
            self::SimpleAverage => [],
        };
    }

    public function requiredVariableCodes(): array
    {
        return array_keys($this->requiredVariables());
    }
}
