<?php

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Vai trò theo địa bàn. Thẩm định nhu cầu chuyển từ business_admin sang BQL KCN và Sở Nội vụ. */
return new class extends Migration
{
    private const ROLES = [
        RoleEnum::WardOfficer->value     => [P::LABOR_VIEW->value, P::LABOR_MANAGE->value, P::CONSENT_RECORD->value],
        RoleEnum::ZoneManager->value     => [P::DEMAND_CONFIRM->value],
        RoleEnum::LaborDepartment->value => [P::DEMAND_CONFIRM->value, P::LABOR_STATISTICS->value, P::REPORTS_VIEW->value],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach (self::ROLES as $name => $permissions) {
            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            }
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web', 'organization_id' => null])->givePermissionTo($permissions);
        }
        $this->businessAdmin()?->revokePermissionTo(P::DEMAND_CONFIRM->value);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::whereIn('name', array_keys(self::ROLES))->whereNull('organization_id')->get()->each->delete();
        $this->businessAdmin()?->givePermissionTo(P::DEMAND_CONFIRM->value);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function businessAdmin(): ?Role
    {
        return Role::where('name', RoleEnum::BusinessAdmin->value)->where('guard_name', 'web')->whereNull('organization_id')->first();
    }
};
