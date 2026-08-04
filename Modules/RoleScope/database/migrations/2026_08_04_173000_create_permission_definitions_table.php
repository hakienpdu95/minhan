<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-RBAC-002 (GAP_ANALYSIS_v1.0.md §3.3 RBAC-01/02): catalog permission
 * theo resource+action+scope — BỔ SUNG metadata lên trên `permissions` (Spatie)
 * hiện có, KHÔNG thay thế. 200+ PermissionEnum case + @can() trong 37 module đang
 * hoạt động — thay thế toàn bộ rủi ro quá cao cho 1 lượt. Bảng này là "danh mục
 * có thể tra cứu" resource/action/scope cho permission hiện có, và là nơi RoleScope
 * (RBAC-02) khai báo permission nào scope-aware (constrained_by_scope=true).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('permission_name', 150)->unique()->comment('Khớp permissions.name (Spatie) — không FK vì permissions không tenant-scoped');
            $table->string('resource', 100);
            $table->string('action', 50);
            $table->string('default_scope', 20)->default('tenant')->comment('tenant|org_unit|subtree|self|owned|project');
            $table->boolean('constrained_by_scope')->default(false)->comment('true nếu RoleScope (scope_branch_id/scope_dept_id) áp dụng được cho permission này — RBAC-02');
            $table->string('sensitivity', 20)->default('normal')->comment('normal|high — high dùng cho RBAC-04 two-person approval / AUTH MFA');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['resource', 'action'], 'idx_permission_definitions_resource_action');
        });

        DB::statement("ALTER TABLE permission_definitions ADD CONSTRAINT chk_pd_scope CHECK (default_scope IN ('tenant','org_unit','subtree','self','owned','project'))");
        DB::statement("ALTER TABLE permission_definitions ADD CONSTRAINT chk_pd_sensitivity CHECK (sensitivity IN ('normal','high'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_definitions');
    }
};
