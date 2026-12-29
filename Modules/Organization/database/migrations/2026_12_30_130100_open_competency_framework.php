<?php

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum as R;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\CompetencyFramework\Support\OpenCode;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Khung năng lực mở: mã bất biến, tầng Kỹ năng dưới Bộ chuẩn, và thông tin ban hành của từng phiên bản khung. */
return new class extends Migration
{
    private const REVIEW = ['legal_basis', 'replaced_by_code', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'returned_reason', 'returned_at'];

    public function up(): void
    {
        if (! Schema::hasColumn('competency_frameworks', 'legal_basis')) {
            Schema::table('competency_frameworks', function (Blueprint $table) {
                $table->string('legal_basis', 500)->nullable()->comment('Căn cứ ban hành (số, ngày quyết định)');
                $table->string('replaced_by_code', 80)->nullable()->comment('Phiên bản thay thế, dạng mã@phiên bản');
                $table->foreignUuid('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('submitted_at')->nullable()->comment('Thời điểm gửi duyệt');
                $table->foreignUuid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('approved_at')->nullable()->comment('Thời điểm duyệt');
                $table->string('returned_reason', 500)->nullable()->comment('Lý do trả lại gần nhất, xóa khi gửi duyệt lại');
                $table->timestamp('returned_at')->nullable()->comment('Thời điểm trả lại gần nhất');
            });
        }

        if (! Schema::hasColumn('competencies', 'open_code')) {
            Schema::table('competencies', fn (Blueprint $table) => $table->string('open_code', 20)->nullable()->unique()->comment('Mã bất biến của Bộ chuẩn, không mang mã tỉnh hay nhóm'));
            foreach (DB::table('competencies')->join('competency_domains', 'competency_domains.id', '=', 'competencies.domain_id')->get(['competencies.id', 'competencies.code', 'competency_domains.code as domain']) as $row) {
                DB::table('competencies')->where('id', $row->id)->update(['open_code' => OpenCode::from(OpenCode::STANDARD, "{$row->domain}|{$row->code}")]);
            }
            Schema::table('competencies', fn (Blueprint $table) => $table->string('open_code', 20)->nullable(false)->comment('Mã bất biến của Bộ chuẩn, không mang mã tỉnh hay nhóm')->change());
        }

        if (! Schema::hasTable('skills')) {
            Schema::create('skills', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('competency_id')->constrained('competencies')->restrictOnDelete();
                $table->string('open_code', 20)->unique()->comment('Mã bất biến của Kỹ năng, không mang mã tỉnh hay nhóm');
                $table->string('ref_code', 50)->nullable()->comment('Mã tham chiếu để hiển thị, đổi được');
                $table->timestamps();
                $table->unique(['competency_id', 'ref_code']);
            });
        }

        if (! Schema::hasTable('skill_versions')) {
            Schema::create('skill_versions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('competency_version_id')->constrained('competency_versions')->restrictOnDelete();
                $table->foreignUuid('skill_id')->constrained('skills')->restrictOnDelete();
                $table->string('name')->comment('Tên kỹ năng');
                $table->text('definition')->nullable()->comment('Mô tả kỹ năng');
                $table->string('replaced_by_code', 20)->nullable()->comment('Mã kỹ năng thay thế; có mã này là không dùng nữa');
                $table->unsignedInteger('sort_order')->nullable()->comment('Thứ tự trong Bộ chuẩn');
                $table->timestamps();
                $table->unique(['competency_version_id', 'skill_id']);
            });
        }

        // Cột có sẵn trên máy cài mới; khóa ngoại thêm riêng vì trong JSON bảng criteria đứng trước skill_versions.
        if (! Schema::hasColumn('criteria', 'skill_version_id')) {
            Schema::table('criteria', fn (Blueprint $table) => $table->foreignUuid('skill_version_id')->nullable()->comment('Kỹ năng của tiêu chí; trống = tiêu chí chung của Bộ chuẩn'));
        }
        if (! in_array(['skill_version_id'], array_column(Schema::getForeignKeys('criteria'), 'columns'), true)) {
            Schema::table('criteria', fn (Blueprint $table) => $table->foreign('skill_version_id')->references('id')->on('skill_versions')->nullOnDelete());
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE competency_frameworks DROP CONSTRAINT IF EXISTS competency_frameworks_two_people');
            DB::statement('ALTER TABLE competency_frameworks ADD CONSTRAINT competency_frameworks_two_people CHECK (approved_by IS NULL OR (submitted_by IS NOT NULL AND approved_by <> submitted_by))');
        }

        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate(['name' => P::CFM_APPROVE->value, 'guard_name' => 'web']);
            Role::with('permissions')->where('name', R::BusinessAdmin->value)->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE competency_frameworks DROP CONSTRAINT IF EXISTS competency_frameworks_two_people');
        Schema::table('criteria', function (Blueprint $table) {
            $table->dropForeign(['skill_version_id']);
            $table->dropColumn('skill_version_id');
        });
        Schema::dropIfExists('skill_versions');
        Schema::dropIfExists('skills');
        Schema::table('competencies', fn (Blueprint $table) => $table->dropColumn('open_code'));
        Schema::table('competency_frameworks', function (Blueprint $table) {
            $table->dropForeign(['submitted_by']);
            $table->dropForeign(['approved_by']);
            $table->dropColumn(self::REVIEW);
        });
        Permission::where('name', P::CFM_APPROVE->value)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
