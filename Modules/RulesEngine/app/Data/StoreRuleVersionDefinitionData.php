<?php

namespace Modules\RulesEngine\Data;

use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Numeric;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class StoreRuleVersionDefinitionData extends Data
{
    public function __construct(
        #[Required, StringType, Max(20)]
        public readonly string $variable_code,

        #[Required, StringType, Max(255)]
        public readonly string $variable_name,

        #[Required, In(['integer', 'decimal', 'boolean'])]
        public readonly string $data_type,

        #[Required, Numeric, Between(0, 999.9999)]
        public readonly float $value,

        #[BooleanType]
        public readonly bool $is_required = true,
    ) {}

    public static function messages(): array
    {
        return [
            'variable_code.required' => 'Vui lòng nhập mã biến số.',
            'variable_name.required' => 'Vui lòng nhập tên giải thích biến số.',
            'value.required'         => 'Vui lòng nhập giá trị trọng số.',
            'value.between'          => 'Trọng số phải từ :min đến :max.',
            'data_type.required'     => 'Vui lòng chọn kiểu dữ liệu.',
        ];
    }
}
