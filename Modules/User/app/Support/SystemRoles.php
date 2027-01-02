<?php

namespace Modules\User\Support;

use App\Enums\RoleEnum;
use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

/** Đọc và ghi các vai trò của một tài khoản trong đơn vị của chính tài khoản đó, không phụ thuộc người đang xem đứng ở đơn vị nào. */
final class SystemRoles
{
    /** @return list<string> vai trò chính đứng đầu */
    public static function of(User $user): array
    {
        return self::inUnitOf($user, $user->organization_id, fn () => self::sort($user->getRoleNames()->all()));
    }

    /** @param list<string> $roles */
    public static function sync(User $user, array $roles): void
    {
        self::inUnitOf($user, $user->organization_id, function () use ($user, $roles) {
            // Vai trò không có trên biểu mẫu (super-admin) chỉ đặt bằng dòng lệnh nên giữ nguyên.
            $kept = array_filter($user->getRoleNames()->all(), fn (string $name) => RoleEnum::tryFrom($name) === null);
            $user->syncRoles([...$roles, ...$kept]);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * CSDL không đánh dấu vai trò chính, nên lấy vai trò có phạm vi rộng nhất đứng đầu; "Cá nhân" đứng sau các vai quản lý.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function sort(array $names): array
    {
        $order = array_map(fn (RoleEnum $r) => $r->value, [
            RoleEnum::SystemAdmin, RoleEnum::BusinessAdmin, RoleEnum::OrgManager, RoleEnum::TrainingCenter, RoleEnum::Assessor, RoleEnum::Individual,
        ]);
        $rank = fn (string $name) => ($i = array_search($name, $order, true)) === false ? -1 : $i;
        usort($names, fn (string $a, string $b) => $rank($a) <=> $rank($b) ?: strcmp($a, $b));

        return $names;
    }

    private static function inUnitOf(User $user, ?string $organizationId, \Closure $work): mixed
    {
        $previous = getPermissionsTeamId();
        try {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            setPermissionsTeamId($organizationId);

            return $work();
        } finally {
            setPermissionsTeamId($previous);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
