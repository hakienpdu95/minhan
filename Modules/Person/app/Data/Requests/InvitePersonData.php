<?php

namespace Modules\Person\Data\Requests;

use Spatie\LaravelData\Attributes\Validation\Email;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class InvitePersonData extends Data
{
    public function __construct(
        #[Nullable, IntegerType]
        public readonly ?int $person_id,

        #[Required, StringType, Max(255)]
        public readonly string $legal_name,

        #[Required, Email, Max(255)]
        public readonly string $email,

        #[Nullable, StringType, Max(20)]
        public readonly ?string $phone,

        #[Nullable, IntegerType]
        public readonly ?int $proposed_role_id,
    ) {}

    public static function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
        ];
    }
}
