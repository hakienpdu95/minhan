<?php

namespace Modules\RoleProfile\Data;

use Illuminate\Validation\Rule;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Models\JobCategory;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class StoreJobPositionData extends Data
{
    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $name,

        #[Nullable, StringType, Max(50)]
        public readonly ?string $code,

        public readonly ?string $job_category_code,

        #[Nullable, Exists('organizations', 'id')]
        public readonly ?string $organization_id,

        public readonly JobPositionSectorType $sector_type = JobPositionSectorType::Common,
        public readonly JobPositionStatus $status = JobPositionStatus::Active,
    ) {}

    public static function rules(): array
    {
        return [
            'job_category_code' => [
                'nullable', 'string',
                Rule::exists('job_categories', 'code')
                    ->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'name.required'             => 'Vui lòng nhập tên vị trí.',
            'name.max'                  => 'Tên vị trí không được vượt quá :max ký tự.',
            'code.max'                  => 'Mã nội bộ không được vượt quá :max ký tự.',
            'job_category_code.exists' => 'Vui lòng chọn nghề ở cấp 4 hoặc cấp 5 của danh mục nghề nghiệp quốc gia.',
            'organization_id.exists'    => 'Tổ chức được chọn không hợp lệ.',
        ];
    }
}
