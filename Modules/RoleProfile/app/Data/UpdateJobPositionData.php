<?php

namespace Modules\RoleProfile\Data;

use Modules\RoleProfile\Enums\JobPositionStatus;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class UpdateJobPositionData extends Data
{
    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $name,

        #[Nullable, StringType, Max(50)]
        public readonly ?string $code,

        #[Nullable, StringType, Exists('job_categories', 'code')]
        public readonly ?string $job_category_code,

        public readonly JobPositionStatus $status,
    ) {}
}
