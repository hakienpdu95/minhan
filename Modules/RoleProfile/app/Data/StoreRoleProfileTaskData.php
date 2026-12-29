<?php

namespace Modules\RoleProfile\Data;

use Modules\RoleProfile\Enums\TaskComplexityLevel;
use Modules\RoleProfile\Enums\TaskRiskLevel;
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

        #[Nullable, StringType, Max(100)]
        public readonly ?string $frequency,

        #[Nullable, StringType]
        public readonly ?string $description,

        public readonly ?TaskComplexityLevel $complexity_level = null,

        public readonly ?TaskRiskLevel $risk_level = null,
        #[Nullable, StringType]
        public readonly ?string $expected_output = null,
        #[Nullable, StringType]
        public readonly ?string $evaluation_criteria = null,
    ) {}
}
