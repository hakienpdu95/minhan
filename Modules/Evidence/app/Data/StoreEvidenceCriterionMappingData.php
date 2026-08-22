<?php

namespace Modules\Evidence\Data;

use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Numeric;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

class StoreEvidenceCriterionMappingData extends Data
{
    public function __construct(
        #[Required, Uuid, Exists('criteria', 'id')]
        public readonly string $criterion_id,

        #[Nullable, Numeric]
        public readonly ?float $relevance_score = null,

        #[Nullable, Numeric]
        public readonly ?float $confidence_score = null,
    ) {}

    public static function messages(): array
    {
        return [
            'criterion_id.required' => 'Vui lòng chọn tiêu chí cần ánh xạ.',
            'criterion_id.exists'   => 'Tiêu chí không tồn tại.',
        ];
    }
}
