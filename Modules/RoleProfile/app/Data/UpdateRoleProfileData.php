<?php

namespace Modules\RoleProfile\Data;

use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\Date;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class UpdateRoleProfileData extends Data
{
    public function __construct(
        #[Nullable, Date]
        public readonly ?string $effective_from,

        #[Nullable, Date, AfterOrEqual('effective_from')]
        public readonly ?string $effective_to,

        #[Nullable, StringType]
        public readonly ?string $responsibility_scope,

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
        return ['effective_to.after_or_equal' => 'Ngày hết hiệu lực không được trước ngày hiệu lực.'];
    }
}
