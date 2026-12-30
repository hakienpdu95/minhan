<?php

namespace Modules\RoleProfile\Data;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class StoreRoleProfileTaskData extends Data
{
    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $name,

        #[Nullable, StringType]
        public readonly ?string $description,

        #[Nullable, StringType]
        public readonly ?string $expected_output = null,
        #[Nullable, StringType]
        public readonly ?string $evaluation_criteria = null,
    ) {}
}
