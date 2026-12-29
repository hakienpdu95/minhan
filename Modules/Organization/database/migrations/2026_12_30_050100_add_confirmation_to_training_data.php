<?php

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum as R;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Sở Nội vụ xác nhận số liệu đào tạo; người xác nhận phải khác người nhập. */
return new class extends Migration
{
    private const TABLES = ['training_offerings', 'training_equipment'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name)) {
                continue;
            }
            if (! Schema::hasColumn($name, 'status')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->string('status', 20)->default('cho_xac_nhan')->index()->after('entered_by')->comment('cho_xac_nhan/da_xac_nhan');
                    $table->foreignUuid('confirmed_by')->nullable()->after('status')->comment('Người xác nhận')->constrained('users')->restrictOnDelete();
                    $table->timestamp('confirmed_at')->nullable()->after('confirmed_by')->comment('Thời điểm xác nhận');
                });
            }
            if ($this->isMysql()) {
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_two_people");
                DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_two_people CHECK (entered_by IS NULL OR confirmed_by IS NULL OR entered_by <> confirmed_by)");
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_confirmed");
                DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_confirmed CHECK ((status = 'da_xac_nhan') = (confirmed_by IS NOT NULL))");
            }
        }

        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate(['name' => P::TRAINING_DATA_CONFIRM->value, 'guard_name' => 'web']);
            Role::with('permissions')->where('name', R::LaborDepartment->value)->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name) || ! Schema::hasColumn($name, 'status')) {
                continue;
            }
            if ($this->isMysql()) {
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_two_people");
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_confirmed");
            }
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('confirmed_by');
                $table->dropIndex(['status']);
                $table->dropColumn(['status', 'confirmed_at']);
            });
        }

        Permission::where('name', P::TRAINING_DATA_CONFIRM->value)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function isMysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
