<?php

namespace Modules\Campaign\Data;

use Modules\Campaign\Enums\CampaignStatus;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class StoreCampaignData extends Data
{
    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $name,

        #[Nullable, StringType]
        public readonly ?string $description,

        #[Nullable, Exists('organizations', 'id')]
        public readonly ?string $organization_id,

        #[Required]
        public readonly string $start_date,

        #[Nullable, AfterOrEqual('start_date')]
        public readonly ?string $end_date,

        public readonly CampaignStatus $status = CampaignStatus::Draft,
    ) {}
}
