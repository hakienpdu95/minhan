<?php

namespace Modules\RoleScope\Data\Requests;

use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

class CreateDelegationData extends Data
{
    public function __construct(
        #[Required, IntegerType]
        public readonly int $delegatee_id,

        #[Required, ArrayType]
        public readonly array $permission_names,

        #[Required, Max(2000)]
        public readonly string $reason,

        #[Required]
        public readonly string $start_at,

        #[Required]
        public readonly string $end_at,
    ) {}

    public static function rules(): array
    {
        return [
            'delegatee_id'      => ['required', 'integer', 'exists:users,id'],
            'permission_names'  => ['required', 'array', 'min:1'],
            'permission_names.*' => ['string'],
            'reason'            => ['required', 'string', 'max:2000'],
            'start_at'          => ['required', 'date'],
            'end_at'            => ['required', 'date', 'after:start_at'],
        ];
    }
}
