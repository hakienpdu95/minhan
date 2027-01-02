<?php

namespace Modules\User\Data;

use App\Enums\RoleEnum;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Modules\Organization\Enums\MemberRole;
use Modules\User\Data\Concerns\ValidatesExtraRoles;
use Modules\User\Data\Concerns\ValidatesUserAreas;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

class StoreUserData extends Data
{
    use ValidatesExtraRoles;
    use ValidatesUserAreas;

    public function __construct(
        #[Required, StringType, Max(255)]
        public readonly string $name,

        // email + password validated via rules() — needs dynamic/complex rules
        public readonly string $email,
        public readonly string $password,

        // nullable — Individual/SystemAdmin không thuộc tổ chức nào
        public readonly ?string $organization_id,

        // Cấp bậc nội bộ tổ chức (owner/admin/manager/member) — bắt buộc khi có organization_id
        public readonly ?string $org_role,

        #[Nullable, StringType, Max(50)]
        public readonly ?string $department,

        public readonly ?string $position_id,

        // system_role validated via rules()
        public readonly string $system_role,

        public readonly bool $is_active = true,

        public readonly bool $send_welcome_email = false,

        public readonly array $ward_codes = [],

        public readonly array $zone_ids = [],

        // Các vai kiêm thêm, cùng đơn vị với vai chính
        public readonly array $extra_roles = [],
    ) {}

    public static function rules(): array
    {
        $allowedRoles   = implode(',', array_column(RoleEnum::cases(), 'value'));
        $orgOptionalFor = implode(',', array_map(
            fn ($r) => $r->value,
            array_filter(RoleEnum::cases(), fn ($r) => ! $r->requiresOrganization())
        ));

        return [
            'email'            => ['required', 'email:rfc,dns', 'max:255', Rule::unique('users', 'email')],
            'password'         => [
                'required', 'string', 'confirmed',
                Password::default(),
            ],
            'system_role'      => ['required', 'string', "in:$allowedRoles"],
            'organization_id'  => ["required_unless:system_role,$orgOptionalFor", 'nullable', 'exists:organizations,id'],
            'org_role'         => ['required_with:organization_id', 'nullable', Rule::in(MemberRole::values())],
            'position_id'      => ['nullable', 'exists:job_positions,id'],
            ...self::areaRules(),
            ...self::extraRoleRules(),
        ];
    }

    public static function messages(): array
    {
        return [
            ...self::areaMessages(),
            ...self::extraRoleMessages(),
            'email.unique'            => 'Email này đã được sử dụng. Nếu user đang ở tổ chức khác, hãy dùng chức năng mời.',
            'password.min'            => 'Mật khẩu tối thiểu :min ký tự.',
            'password.mixed_case'     => 'Mật khẩu phải có cả chữ HOA và chữ thường.',
            'password.letters'        => 'Mật khẩu phải chứa ít nhất một chữ cái.',
            'password.numbers'        => 'Mật khẩu phải chứa ít nhất một chữ số.',
            'password.confirmed'      => 'Xác nhận mật khẩu không khớp.',
            'system_role.in'          => 'Vai trò không hợp lệ.',
            'organization_id.required_unless' => 'Vui lòng chọn tổ chức.',
            'organization_id.exists'  => 'Tổ chức không tồn tại.',
            'org_role.required_with'  => 'Vui lòng chọn cấp bậc trong tổ chức.',
        ];
    }
}
