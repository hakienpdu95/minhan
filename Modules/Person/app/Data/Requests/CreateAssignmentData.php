<?php

namespace Modules\Person\Data\Requests;

use Modules\Person\Enums\AssignmentType;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

class CreateAssignmentData extends Data
{
    public function __construct(
        #[Required, IntegerType]
        public readonly int $person_id,

        #[Required, IntegerType]
        public readonly int $position_id,

        public readonly AssignmentType $type,

        #[Required]
        public readonly float $fte,

        public readonly bool $is_primary,

        #[Required]
        public readonly string $start_date,

        #[Nullable]
        public readonly ?string $end_date,

        #[Nullable, Max(2000)]
        public readonly ?string $retroactive_reason,
    ) {}

    public static function rules(): array
    {
        return [
            'person_id'   => ['required', 'integer', 'exists:persons,id'],
            'position_id' => ['required', 'integer', 'exists:positions,id'],
            'fte'         => ['required', 'numeric', 'min:0.01', 'max:1'],
            'start_date'  => ['required', 'date'],
            'end_date'    => ['nullable', 'date', 'after_or_equal:start_date'],
        ];
    }
}
