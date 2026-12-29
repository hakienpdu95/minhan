<?php

namespace Modules\RoleProfile\Data;

use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Exists;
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

        #[Nullable, Between(1, 60)]
        public readonly ?int $review_cycle_months,

        #[Nullable, Exists('users', 'id')]
        public readonly ?string $approver_id,

        public readonly RoleProfileStatus $status,
        /** Không gửi thì giữ nguyên. */
        public readonly ?array $job_description = null,
    ) {}

    public static function rules(): array
    {
        return ['job_description' => ['nullable', 'array:' . implode(',', array_keys(RoleProfile::SECTIONS))], 'job_description.*' => ['nullable', 'string', 'max:20000']];
    }

    public static function messages(): array
    {
        return [
            'review_cycle_months.between' => 'Chu kỳ rà soát phải từ :min đến :max tháng.',
            'approver_id.exists'          => 'Người phê duyệt không hợp lệ.',
        ];
    }
}
