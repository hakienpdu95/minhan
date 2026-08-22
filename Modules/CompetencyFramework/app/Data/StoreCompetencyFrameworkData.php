<?php

namespace Modules\CompetencyFramework\Data;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\Validation\Unique;
use Spatie\LaravelData\Data;

class StoreCompetencyFrameworkData extends Data
{
    public function __construct(
        #[Required, StringType, Max(50), Unique('competency_frameworks', 'code')]
        public readonly string $code,

        #[Required, StringType, Max(255)]
        public readonly string $name,

        #[Required, StringType, Max(20)]
        public readonly string $version,

        #[Nullable, StringType]
        public readonly ?string $description = null,
    ) {}

    public static function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã khung.',
            'code.unique'   => 'Mã khung này đã tồn tại.',
            'name.required' => 'Vui lòng nhập tên khung.',
        ];
    }
}
