<?php

namespace Modules\RoleProfile\Data;

use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Enums\JobPositionStatus;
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

        #[Nullable, StringType, Exists('job_categories', 'code')]
        public readonly ?string $job_category_code,

        #[Nullable, Exists('organizations', 'id')]
        public readonly ?string $organization_id,

        public readonly JobPositionSectorType $sector_type = JobPositionSectorType::Common,
        public readonly JobPositionStatus $status = JobPositionStatus::Active,
    ) {}

    public static function messages(): array
    {
        return [
            'name.required'             => 'Vui lòng nhập tên vị trí.',
            'name.max'                  => 'Tên vị trí không được vượt quá :max ký tự.',
            'code.max'                  => 'Mã nội bộ không được vượt quá :max ký tự.',
            'job_category_code.exists' => 'Mã nhóm nghề quốc gia không hợp lệ.',
            'organization_id.exists'    => 'Tổ chức được chọn không hợp lệ.',
        ];
    }
}
