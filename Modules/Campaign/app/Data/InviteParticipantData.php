<?php

namespace Modules\Campaign\Data;

use Spatie\LaravelData\Attributes\Validation\Email;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

class InviteParticipantData extends Data
{
    public function __construct(
        #[Required, Email, Exists('users', 'email')]
        public readonly string $email,

        #[Nullable]
        public readonly ?string $target_position_id,
    ) {}
}
