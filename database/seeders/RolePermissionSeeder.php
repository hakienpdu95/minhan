<?php

namespace Database\Seeders;

use App\Enums\PermissionEnum as P;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->createAllPermissions();
        $this->pruneRetiredPermissions();
        $this->createRolesWithPermissions();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    private function createAllPermissions(): void
    {
        foreach (P::cases() as $permission) {
            Permission::firstOrCreate([
                'name'       => $permission->value,
                'guard_name' => 'web',
            ]);
        }
    }

    private const MANAGED_ELSEWHERE = [
        'activitylog.view',
        'activitylog.export',
        'activitylog.manage_alerts',
    ];

    private function pruneRetiredPermissions(): void
    {
        $keepNames = array_merge(array_column(P::cases(), 'value'), self::MANAGED_ELSEWHERE);

        Permission::where('guard_name', 'web')
            ->whereNotIn('name', $keepNames)
            ->get()
            ->each(fn (Permission $permission) => $permission->delete());
    }

    private function createRolesWithPermissions(): void
    {
        foreach ($this->rolePermissionMap() as $roleName => $permissions) {
            $role = Role::firstOrCreate([
                'name'       => $roleName,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($permissions);
        }
    }

    private function rolePermissionMap(): array
    {
        return config('permissions');
    }
}
