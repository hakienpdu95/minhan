<?php

namespace Modules\Appraisal\Data;

use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\Date;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

class StoreAppraisalCycleData extends Data
{
    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $name,

        #[Required, Date]
        public readonly string $start_date,

        #[Nullable, Date, AfterOrEqual('start_date')]
        public readonly ?string $end_date = null,

        #[Nullable, Uuid, Exists('organizations', 'id')]
        public readonly ?string $organization_id = null,
    ) {}

    public static function messages(): array
    {
        return [
            'name.required'       => 'Vui lòng nhập tên đợt đánh giá.',
            'start_date.required' => 'Vui lòng chọn ngày bắt đầu.',
            'end_date.after_or_equal' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.',
        ];
    }
}
