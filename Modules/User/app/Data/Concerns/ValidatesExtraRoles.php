<?php

namespace Modules\User\Data\Concerns;

use App\Enums\RoleEnum;
use Closure;
use Illuminate\Validation\Rule;

/** Một tài khoản kiêm nhiều vai trong cùng đơn vị. Vai theo địa bàn, giám sát và quản trị hệ thống phải đứng riêng. */
trait ValidatesExtraRoles
{
    /** @return list<string> mọi vai được gán, vai chính đứng đầu */
    public function roles(): array
    {
        return array_values(array_unique([$this->system_role, ...$this->extra_roles]));
    }

    protected static function extraRoleRules(): array
    {
        return [
            'extra_roles'   => ['array', function (string $attribute, mixed $value, Closure $fail) {
                $main = RoleEnum::tryFrom((string) request()->input('system_role'));
                match (true) {
                    array_filter((array) $value) === []       => null,
                    $main === null || ! $main->isCombinable() => $fail('Vai trò chính đã chọn phải dùng riêng, không kiêm thêm vai khác.'),
                    blank(request()->input('organization_id')) => $fail('Kiêm thêm vai thì phải chọn tổ chức.'),
                    default                                    => null,
                };
            }],
            'extra_roles.*' => ['string', 'distinct', Rule::in(array_column(RoleEnum::combinable(), 'value'))],
        ];
    }

    protected static function extraRoleMessages(): array
    {
        return ['extra_roles.*.in' => 'Vai này phải dùng riêng, không kiêm được.', 'extra_roles.*.distinct' => 'Một vai được chọn hai lần.'];
    }
}
