<?php

use App\Enums\PermissionEnum;
use App\Enums\RoleEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Chỉ thêm quyền mới; không chạy lại RolePermissionSeeder vì seeder ghi đè quyền đã chỉnh tay của mọi vai trò. */
return new class extends Migration
{
    /** Quyền => vai trò được gán. */
    private function grants(): array
    {
        return [
            PermissionEnum::DEMAND_MANAGE->value  => [RoleEnum::BusinessAdmin->value, RoleEnum::OrgManager->value],
            PermissionEnum::DEMAND_CONFIRM->value => [RoleEnum::BusinessAdmin->value],
        ];
    }

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->grants() as $name => $roles) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            Role::with('permissions')->whereIn('name', $roles)->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys($this->grants()))->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
