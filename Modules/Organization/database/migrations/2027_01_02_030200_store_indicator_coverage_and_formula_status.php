<?php

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum as R;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Giá trị chỉ số lưu lúc chốt kỳ kèm độ phủ và trạng thái công thức. Công thức chưa duyệt vẫn lưu được, nhưng luôn mang trạng thái "tracking". */
return new class extends Migration
{
    private const CHECKS = [
        'indicators' => [
            'indicators_approval' => '(formula_approved_basis IS NULL) = (formula_approved_by IS NULL)',
        ],
        'indicator_values' => [
            'indicator_values_formula_status' => "formula_status IN ('tracking', 'approved') AND (formula_status = 'approved') = (approval_ref IS NOT NULL) AND (formula_status = 'approved') = (approved_by IS NOT NULL)",
            'indicator_values_coverage'       => '(covered_count IS NULL) = (population_count IS NULL) AND (covered_count IS NULL OR covered_count <= population_count)',
        ],
    ];

    /** Dòng danh mục mới, chép từ file nguồn JSON cho máy đã nạp danh mục; máy mới thì db:seed nạp. */
    private const CATALOGUE = ['indicators' => ['datafiles/indicators.json', 'DON-DT'], 'data_sources' => ['datafiles/data_sources.json', 'HE-THONG']];

    public function up(): void
    {
        if (! Schema::hasColumn('indicators', 'formula_approved_by')) {
            Schema::table('indicators', function (Blueprint $table) {
                $table->foreignUuid('formula_approved_by')->nullable()->comment('Người ghi nhận phê duyệt công thức')->constrained('users')->restrictOnDelete();
                $table->timestamp('formula_approved_at')->nullable()->comment('Thời điểm ghi nhận phê duyệt');
            });
        }
        if (! Schema::hasColumn('indicator_values', 'formula_status')) {
            Schema::table('indicator_values', function (Blueprint $table) {
                $table->unsignedInteger('covered_count')->nullable()->comment('Độ phủ: số đã có dữ liệu');
                $table->unsignedInteger('population_count')->nullable()->comment('Độ phủ: tổng số lẽ ra phải có');
                $table->string('formula_status', 20)->default('tracking')->comment('tracking: số theo dõi; approved: công thức đã duyệt lúc lưu');
                $table->string('approval_ref')->nullable()->comment('Văn bản phê duyệt công thức, chép lúc lưu');
                $table->foreignUuid('approved_by')->nullable()->comment('Người ghi nhận phê duyệt, chép lúc lưu')->constrained('users')->restrictOnDelete();
                $table->boolean('is_synthetic')->default(false)->comment('Có tính cả dữ liệu giả lập');
                $table->json('details')->nullable()->comment('Các số thành phần, số thật; không trả thẳng ra ngoài');
            });
        }
        foreach (self::CHECKS as $table => $checks) {
            foreach ($checks as $name => $condition) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
        foreach (self::CATALOGUE as $table => [$file, $code]) {
            if (DB::table($table)->exists() && DB::table($table)->where('code', $code)->doesntExist()) {
                $row = collect(json_decode(file_get_contents(base_path($file)), true))->firstWhere('code', $code);
                DB::table($table)->insert([...$row, 'id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate(['name' => P::INDICATOR_APPROVE->value, 'guard_name' => 'web']);
            Role::with('permissions')->where(['name' => R::Regulator->value, 'guard_name' => 'web'])->whereNull('organization_id')->get()->each->givePermissionTo($permission);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /** Kỳ đã chốt có giá trị chỉ số thì không lùi: cột bị bỏ là mất độ phủ và trạng thái công thức, không dựng lại được. */
    public function down(): void
    {
        if (DB::table('indicator_values')->whereNotNull('covered_count')->orWhere('formula_status', 'approved')->exists()) {
            throw new RuntimeException('Đã có giá trị chỉ số lưu kèm độ phủ, không lùi được. Hãy khôi phục từ bản sao lưu nếu cần.');
        }
        Permission::where('name', P::INDICATOR_APPROVE->value)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::CATALOGUE as $table => [, $code]) {
            DB::table($table)->where('code', $code)->delete();
        }
        foreach (self::CHECKS as $table => $checks) {
            foreach (array_keys($checks) as $name) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
            }
        }
        Schema::table('indicator_values', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['covered_count', 'population_count', 'formula_status', 'approval_ref', 'is_synthetic', 'details']);
        });
        Schema::table('indicators', function (Blueprint $table) {
            $table->dropConstrainedForeignId('formula_approved_by');
            $table->dropColumn('formula_approved_at');
        });
    }
};
