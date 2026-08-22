<?php

namespace Modules\RoleProfile\Data;

use Modules\RoleProfile\Enums\RoleProfileStatus;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class UpdateRoleProfileData extends Data
{
    public function __construct(
        #[Nullable]
        public readonly ?string $effective_from,

        #[Nullable, AfterOrEqual('effective_from')]
        public readonly ?string $effective_to,

        #[Nullable, StringType, Max(255)]
        public readonly ?string $target_output,

        #[Nullable, StringType]
        public readonly ?string $responsibility_scope,

        public readonly RoleProfileStatus $status,
    ) {}
}
