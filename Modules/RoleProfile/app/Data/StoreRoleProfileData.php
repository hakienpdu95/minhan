<?php

namespace Modules\RoleProfile\Data;

use Modules\RoleProfile\Enums\RoleProfileStatus;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class StoreRoleProfileData extends Data
{
    public function __construct(
        #[Required, Exists('job_positions', 'id')]
        public readonly string $job_position_id,

        #[Required, StringType, Max(20)]
        public readonly string $version,

        #[Nullable, Exists('organizations', 'id')]
        public readonly ?string $organization_id,

        #[Nullable]
        public readonly ?string $effective_from,

        #[Nullable, AfterOrEqual('effective_from')]
        public readonly ?string $effective_to,

        #[Nullable, StringType, Max(255)]
        public readonly ?string $target_output,

        #[Nullable, StringType]
        public readonly ?string $responsibility_scope,

        #[Nullable, Between(1, 60)]
        public readonly ?int $review_cycle_months,

        #[Nullable, Exists('users', 'id')]
        public readonly ?string $approver_id,

        public readonly RoleProfileStatus $status = RoleProfileStatus::Draft,
    ) {}

    public static function messages(): array
    {
        return [
            'review_cycle_months.between' => 'Chu kỳ rà soát phải từ :min đến :max tháng.',
            'approver_id.exists'          => 'Người phê duyệt không hợp lệ.',
        ];
    }
}
