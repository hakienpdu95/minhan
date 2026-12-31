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

/** Hồ sơ lao động có người nhập và người xác nhận. Hồ sơ của kỳ đã gửi duyệt hoặc đã chốt coi như đã xác nhận, vì số đã tính trên chúng. */
return new class extends Migration
{
    private const CHECKS = [
        'labor_profiles_status'       => "status IN ('cho_xac_nhan', 'da_xac_nhan')",
        'labor_profiles_confirmation' => "(confirmed_by IS NULL) = (confirmed_at IS NULL) AND (status = 'da_xac_nhan' OR confirmed_by IS NULL)",
        'labor_profiles_two_people'   => 'entered_by IS NULL OR confirmed_by IS NULL OR entered_by <> confirmed_by',
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('labor_profiles', 'status')) {
            Schema::table('labor_profiles', function (Blueprint $table) {
                // Mặc định tạm thời lấp cho dòng cũ: trigger khóa kỳ không cho UPDATE dòng của kỳ đã chốt.
                $table->string('status', 20)->default('da_xac_nhan')->after('is_synthetic')->comment('cho_xac_nhan/da_xac_nhan; chỉ hồ sơ đã xác nhận vào số tổng hợp');
                $table->foreignUuid('entered_by')->nullable()->after('status')->comment('Người nhập hoặc sửa gần nhất')->constrained('users')->restrictOnDelete();
                $table->foreignUuid('confirmed_by')->nullable()->after('entered_by')->comment('Người xác nhận, phải khác người nhập')->constrained('users')->restrictOnDelete();
                $table->timestamp('confirmed_at')->nullable()->after('confirmed_by')->comment('Thời điểm xác nhận');
                $table->foreignUuid('carried_from_id')->nullable()->after('confirmed_at')->comment('Hồ sơ kỳ trước mà dòng này được chép từ đó')->constrained('labor_profiles')->nullOnDelete();
                $table->index(['period_id', 'status']);
            });
            DB::statement("ALTER TABLE labor_profiles ALTER COLUMN status SET DEFAULT 'cho_xac_nhan'");
            DB::statement("UPDATE labor_profiles l JOIN reporting_periods p ON p.id = l.period_id SET l.status = 'cho_xac_nhan' WHERE p.status = 'nhap'");
        }
        foreach (self::CHECKS as $name => $condition) {
            DB::statement("ALTER TABLE labor_profiles DROP CONSTRAINT IF EXISTS {$name}");
            DB::statement("ALTER TABLE labor_profiles ADD CONSTRAINT {$name} CHECK ({$condition})");
        }

        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate(['name' => P::LABOR_CONFIRM->value, 'guard_name' => 'web']);
            Role::with('permissions')->whereIn('name', [R::BusinessAdmin->value, R::WardOfficer->value])->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE labor_profiles DROP CONSTRAINT IF EXISTS {$name}");
        }
        Schema::table('labor_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('carried_from_id');
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropConstrainedForeignId('entered_by');
        });
        // Khóa ngoại period_id có thể đang dùng chỉ mục ghép, nên dựng lại chỉ mục riêng trước khi bỏ.
        Schema::hasIndex('labor_profiles', 'labor_profiles_period_id_foreign') || DB::statement('ALTER TABLE labor_profiles ADD INDEX labor_profiles_period_id_foreign (period_id)');
        Schema::table('labor_profiles', function (Blueprint $table) {
            $table->dropIndex(['period_id', 'status']);
            $table->dropColumn(['status', 'confirmed_at']);
        });
        Permission::where('name', P::LABOR_CONFIRM->value)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
