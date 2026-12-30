<?php

namespace Modules\RoleProfile\Data;

use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

class StoreRoleProfileCompetencyData extends Data
{
    public function __construct(
        #[Required, Uuid]
        public readonly string $competency_id,

        #[Required, Between(1, 5)]
        public readonly int $min_level,

        #[Required, Between(1, 5)]
        public readonly int $target_level,

        #[BooleanType]
        public readonly bool $is_mandatory = true,
    ) {}

    public static function rules(): array
    {
        return ['target_level' => ['required', 'integer', 'between:1,5', 'gte:min_level']];
    }

    public static function messages(): array
    {
        return [
            'competency_id.*'           => 'Chọn bộ chuẩn trong khung năng lực.',
            'min_level.required'        => 'Vui lòng nhập mức tối thiểu.',
            'min_level.between'         => 'Mức tối thiểu phải từ :min đến :max.',
            'target_level.required'     => 'Vui lòng nhập mức mục tiêu.',
            'target_level.between'      => 'Mức mục tiêu phải từ :min đến :max.',
            'target_level.gte'          => 'Mức mục tiêu phải lớn hơn hoặc bằng Mức tối thiểu.',
        ];
    }
}
