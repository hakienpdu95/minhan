<?php

namespace Modules\Evidence\Data;

use Modules\Evidence\Enums\ClarificationRequestType;
use Spatie\LaravelData\Attributes\Validation\Enum;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class StoreClarificationRequestData extends Data
{
    public function __construct(
        #[Required, Enum(ClarificationRequestType::class)]
        public readonly string $request_type,

        #[Required, StringType, Max(255)]
        public readonly string $title,

        #[Nullable]
        public readonly ?string $due_date = null,
    ) {}

    public static function messages(): array
    {
        return [
            'request_type.required' => 'Vui lòng chọn loại yêu cầu.',
            'title.required'        => 'Vui lòng nhập tiêu đề yêu cầu.',
        ];
    }
}
