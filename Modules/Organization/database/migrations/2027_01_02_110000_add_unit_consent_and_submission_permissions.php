<?php

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum as R;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Quản lý đơn vị ghi được phiếu đồng ý Bản sao số và, khi đơn vị bật, nộp minh chứng thay. Chỉ thêm quyền, không đổi bảng. */
return new class extends Migration
{
    private const GRANTS = [
        P::CONSENT_RECORD_TWIN->value => [R::OrgManager->value, R::BusinessAdmin->value, R::WardOfficer->value],
        P::EVIDENCE_SUBMIT_FOR->value => [R::OrgManager->value],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        foreach (self::GRANTS as $name => $roles) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            Role::with('permissions')->whereIn('name', $roles)->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::GRANTS))->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
