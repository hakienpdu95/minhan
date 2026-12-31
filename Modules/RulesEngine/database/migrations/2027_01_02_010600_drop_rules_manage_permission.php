<?php

use App\Enums\RoleEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Màn hình quy tắc chấm điểm đã bỏ nên quyền này không còn chỗ dùng. Bảng quy tắc giữ nguyên. */
return new class extends Migration
{
    private const NAME = 'rules.manage';

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        Permission::where('name', self::NAME)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permission = Permission::firstOrCreate(['name' => self::NAME, 'guard_name' => 'web']);
        Role::with('permissions')->where('name', RoleEnum::BusinessAdmin->value)->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
