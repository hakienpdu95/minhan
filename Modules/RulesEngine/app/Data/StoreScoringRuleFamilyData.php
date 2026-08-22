<?php

namespace Modules\RulesEngine\Data;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\Validation\Unique;
use Spatie\LaravelData\Data;

class StoreScoringRuleFamilyData extends Data
{
    public function __construct(
        #[Required, StringType, Max(50), Unique('scoring_rule_families', 'code')]
        public readonly string $code,

        #[Required, StringType, Max(255)]
        public readonly string $name,

        #[Nullable, StringType, Max(255)]
        public readonly ?string $description = null,
    ) {}

    public static function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã họ quy tắc.',
            'code.unique'   => 'Mã họ quy tắc này đã tồn tại.',
            'name.required' => 'Vui lòng nhập tên quy tắc.',
        ];
    }
}
