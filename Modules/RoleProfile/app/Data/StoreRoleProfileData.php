<?php

namespace Modules\RoleProfile\Data;

use App\Support\AreaScope;
use Illuminate\Validation\Rule;
use Modules\RoleProfile\Support\SelectableCompetencies;
use Spatie\LaravelData\Data;

/** Hồ sơ mới luôn là bản nháp; nội dung và ngày hiệu lực nhập ở trang hồ sơ. */
class StoreRoleProfileData extends Data
{
    public function __construct(
        public readonly string $job_position_id,
        public readonly ?string $organization_id,
        public readonly string $framework_code,
        public readonly ?string $copy_from = null,
    ) {}

    public static function rules(): array
    {
        return [
            'job_position_id' => ['required', 'exists:job_positions,id'],
            'organization_id' => ['nullable', 'exists:organizations,id'],
            'framework_code'  => self::frameworkRules(request()->user() && AreaScope::allOrganizations(request()->user()) ? request('organization_id') : request()->user()?->organization_id),
            // Cùng tổ chức hay không: kiểm tra ở StoreRoleProfileAction, nơi biết tổ chức thật của hồ sơ.
            'copy_from'       => ['nullable', 'uuid'],
        ];
    }

    public static function frameworkRules(?string $organizationId): array
    {
        return ['required', 'string', Rule::in(SelectableCompetencies::options($organizationId ?: null)->pluck('code'))];
    }

    public static function messages(): array
    {
        return ['framework_code.*' => 'Chọn khung năng lực của tổ chức này hoặc khung dùng chung.'];
    }
}
