<?php

namespace Modules\DecisionLog\Data\Requests;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

class RecordDecisionData extends Data
{
    public function __construct(
        #[Required]
        public readonly string $chosen_option,

        #[Nullable, Max(2000)]
        public readonly ?string $rationale,
    ) {}

    public static function rules(): array
    {
        return [
            'chosen_option' => ['required', 'string', 'max:2000'],
            'rationale'     => ['nullable', 'string', 'max:2000'],
        ];
    }

    public static function messages(): array
    {
        return [
            'chosen_option.required' => 'Vui lòng chọn hoặc nhập phương án đã chốt.',
        ];
    }
}
