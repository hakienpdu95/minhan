<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phiên bản hồ sơ vị trí đánh số nguyên riêng cho từng (vị trí, tổ chức), ghi bản nguồn, người tạo, lý do.
 * live_status chỉ có giá trị ở bản nháp và bản đang hiệu lực chưa xóa; chỉ mục duy nhất trên cột này buộc mỗi (vị trí, tổ chức) có tối đa một bản mỗi loại.
 * MariaDB và MySQL không có partial unique index, nhưng chỉ mục duy nhất bỏ qua NULL nên cột tính toán cho kết quả tương đương.
 */
return new class extends Migration
{
    public function up(): void
    {
        $crowded = DB::table('role_profiles')->whereNull('deleted_at')->whereIn('status', ['draft', 'active'])->groupBy('job_position_id', 'organization_id', 'status')->havingRaw('COUNT(*) > 1')->select('job_position_id')->get()->count();
        if ($crowded) {
            throw new RuntimeException("Có {$crowded} vị trí đang có nhiều bản nháp hoặc nhiều bản hiệu lực trong cùng một tổ chức. Xử lý trước rồi chạy lại.");
        }

        if (! Schema::hasColumn('role_profiles', 'version_no')) {
            Schema::table('role_profiles', function (Blueprint $table) {
                $table->unsignedInteger('version_no')->nullable()->after('framework_code')->comment('Số phiên bản, tăng riêng theo (vị trí, tổ chức); hiển thị v1, v2…');
                $table->foreignUuid('source_profile_id')->nullable()->after('version_no')->comment('Bản đã ban hành mà bản này chép từ đó')->constrained('role_profiles')->nullOnDelete();
                $table->string('change_reason', 500)->nullable()->after('source_profile_id')->comment('Lý do tạo phiên bản; trống ở bản đầu tiên');
                $table->foreignUuid('created_by')->nullable()->after('change_reason')->constrained('users')->nullOnDelete();
                $table->string('live_status', 20)->nullable()->after('status')->virtualAs("IF(deleted_at IS NULL AND status IN ('draft', 'active'), status, NULL)");
            });
        }

        DB::statement('UPDATE role_profiles p JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY job_position_id, organization_id ORDER BY created_at, id) AS n FROM role_profiles) x ON x.id = p.id SET p.version_no = x.n WHERE p.version_no IS NULL');

        Schema::table('role_profiles', function (Blueprint $table) {
            $table->unsignedInteger('version_no')->nullable(false)->comment('Số phiên bản, tăng riêng theo (vị trí, tổ chức); hiển thị v1, v2…')->change();
            $table->unique(['job_position_id', 'organization_id', 'version_no'], 'role_profiles_version_no_unique');
            $table->unique(['job_position_id', 'organization_id', 'live_status'], 'role_profiles_one_live_unique');
            // Chiều lùi không dựng lại chỉ mục này, vì hai tổ chức có thể đã cùng có v1.
            Schema::hasIndex('role_profiles', ['job_position_id', 'version'], 'unique') && $table->dropUnique(['job_position_id', 'version']);
            $table->dropColumn('version');
        });
    }

    public function down(): void
    {
        Schema::table('role_profiles', fn (Blueprint $table) => $table->string('version', 20)->default('')->after('framework_code'));
        DB::statement("UPDATE role_profiles SET version = CONCAT('v', version_no)");
        Schema::table('role_profiles', function (Blueprint $table) {
            $table->dropUnique('role_profiles_one_live_unique');
            $table->dropUnique('role_profiles_version_no_unique');
            $table->dropColumn('live_status');
            $table->dropConstrainedForeignId('source_profile_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['version_no', 'change_reason']);
        });
    }
};
