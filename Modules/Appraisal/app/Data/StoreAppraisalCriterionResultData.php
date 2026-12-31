<?php

namespace Modules\Appraisal\Data;

use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

class StoreAppraisalCriterionResultData extends Data
{
    public function __construct(
        #[Required, Uuid, Exists('criteria', 'id')]
        public readonly string $criterion_id,

        #[Required, IntegerType, Min(1), Max(3)]
        public readonly int $confidence_level,

        #[Nullable]
        public readonly bool $is_insufficient_data = false,

        #[Nullable, StringType]
        public readonly ?string $assessor_notes = null,

        #[Nullable]
        public readonly array $mapping_ids = [],

        #[Nullable, StringType]
        public readonly ?string $justification_reason = null,

        #[Nullable]
        public readonly bool $is_below_first_level = false,
    ) {}

    public static function messages(): array
    {
        return [
            'criterion_id.required'      => 'Vui lòng chọn tiêu chí cần chấm.',
            'confidence_level.required'  => 'Vui lòng chọn mức độ tin cậy (C1-C3).',
        ];
    }
}
