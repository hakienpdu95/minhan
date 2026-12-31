<?php

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum as R;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Đầu mối quản trị quyền dữ liệu chỉ xem trạng thái đã rút, không xem kết quả hay minh chứng. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        $permission = Permission::firstOrCreate(['name' => P::CONSENT_STATUS_VIEW->value, 'guard_name' => 'web']);
        Role::with('permissions')->where('name', R::SystemAdmin->value)->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', P::CONSENT_STATUS_VIEW->value)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
