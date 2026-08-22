<?php

namespace Modules\RoleProfile\Data;

use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class StoreRoleProfileCompetencyData extends Data
{
    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $competency_label,

        #[Required, Between(1, 5)]
        public readonly int $min_level,

        #[Required, Between(1, 5)]
        public readonly int $target_level,

        #[BooleanType]
        public readonly bool $is_mandatory = true,
    ) {}

    public static function rules(): array
    {
        return [
            'target_level' => ['gte:min_level'],
        ];
    }

    public static function messages(): array
    {
        return [
            'competency_label.required' => 'Vui lòng nhập tên năng lực.',
            'min_level.required'        => 'Vui lòng nhập mức tối thiểu.',
            'min_level.between'         => 'Mức tối thiểu phải từ :min đến :max.',
            'target_level.required'     => 'Vui lòng nhập mức mục tiêu.',
            'target_level.between'      => 'Mức mục tiêu phải từ :min đến :max.',
            'target_level.gte'          => 'Mức mục tiêu phải lớn hơn hoặc bằng Mức tối thiểu.',
        ];
    }
}
