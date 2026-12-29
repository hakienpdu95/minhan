<?php

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum as R;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Ràng buộc và quyền cho dữ liệu cơ sở đào tạo. */
return new class extends Migration
{
    private const CHECK = 'training_equipment_usable_range';

    private const GRANTS = [
        P::TRAINING_DATA_MANAGE->value => [R::TrainingCenter->value, R::BusinessAdmin->value],
        P::TRAINING_DATA_VIEW->value   => [R::LaborDepartment->value],
    ];

    public function up(): void
    {
        if (Schema::hasTable('training_equipment') && $this->isMysql()) {
            // Bảng mã mặc định bỏ qua dấu: "Máy cưa" và "Máy cửa" sẽ bị coi là một thiết bị.
            DB::statement("ALTER TABLE training_equipment MODIFY name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'Tên thiết bị'");
            DB::statement('ALTER TABLE training_equipment ADD CONSTRAINT ' . self::CHECK . ' CHECK (usable_quantity IS NULL OR usable_quantity <= quantity)');
        }

        if (Schema::hasTable('permissions')) {
            foreach (self::GRANTS as $name => $roles) {
                $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                Role::with('permissions')->whereIn('name', $roles)->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('training_equipment') && $this->isMysql()) {
            DB::statement('ALTER TABLE training_equipment DROP CONSTRAINT IF EXISTS ' . self::CHECK);
        }

        Permission::whereIn('name', array_keys(self::GRANTS))->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function isMysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
