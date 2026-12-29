<?php

namespace Modules\RoleProfile\Data;

use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

class StoreRoleProfileCompetencyData extends Data
{
    public function __construct(
        #[Required, Between(1, 5)]
        public readonly int $min_level,

        #[Required, Between(1, 5)]
        public readonly int $target_level,

        #[BooleanType]
        public readonly bool $is_mandatory = true,

        /** Bộ chuẩn chọn từ khung. Bỏ trống thì phải nhập tên; yêu cầu nhập tay không dùng để chấm điểm được. */
        #[Uuid]
        public readonly ?string $competency_id = null,

        #[StringType, Max(255)]
        public readonly ?string $competency_label = null,
    ) {}

    public static function rules(): array
    {
        return [
            'target_level'     => ['gte:min_level'],
            'competency_label' => ['nullable', 'required_without:competency_id', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'competency_label.required_without' => 'Chọn bộ chuẩn trong khung, hoặc nhập tên năng lực.',
            'min_level.required'        => 'Vui lòng nhập mức tối thiểu.',
            'min_level.between'         => 'Mức tối thiểu phải từ :min đến :max.',
            'target_level.required'     => 'Vui lòng nhập mức mục tiêu.',
            'target_level.between'      => 'Mức mục tiêu phải từ :min đến :max.',
            'target_level.gte'          => 'Mức mục tiêu phải lớn hơn hoặc bằng Mức tối thiểu.',
        ];
    }
}
