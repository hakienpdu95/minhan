<?php

namespace Modules\RoleProfile\Data;

use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class StoreRoleProfileCompetencyData extends Data
{
    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $competency_label,

        #[Required, Between(1, 5)]
        public readonly int $min_level,

        #[Required, Between(1, 5)]
        public readonly int $target_level,

        #[BooleanType]
        public readonly bool $is_mandatory = true,
    ) {}
}
