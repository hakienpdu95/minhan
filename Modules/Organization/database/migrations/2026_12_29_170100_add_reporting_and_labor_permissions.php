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
    /** Quyền => vai trò được gán (null = chưa gán cho ai). */
    private function grants(): array
    {
        return [
            PermissionEnum::REPORTING_PERIOD_SUBMIT->value  => RoleEnum::BusinessAdmin->value,
            PermissionEnum::REPORTING_PERIOD_APPROVE->value => RoleEnum::Regulator->value,
            PermissionEnum::LABOR_SENSITIVE_VIEW->value     => null,
        ];
    }

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->grants() as $name => $role) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            Role::where('name', $role)->where('guard_name', 'web')->whereNull('organization_id')->first()?->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys($this->grants()))->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
