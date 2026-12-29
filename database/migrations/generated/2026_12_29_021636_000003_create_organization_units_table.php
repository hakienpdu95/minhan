<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('organization_units')) {
            return;
        }

        Schema::create('organization_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete()->comment('Tổ chức chủ quản sở hữu đơn vị này');
            $table->foreignUuid('parent_unit_id')->nullable()->constrained('organization_units')->nullOnDelete()->comment('Đơn vị cấp cha (nếu là đơn vị con như Bộ môn thuộc Khoa)');
            $table->string('unit_code', 50)->index()->comment('Mã đơn vị (VD: FIT, KETOAN, DEPT_IT)');
            $table->string('unit_name', 255)->index()->comment('Tên đơn vị (VD: Khoa Công nghệ thông tin, Phòng Kế toán - Tài chính)');
            $table->string('unit_type', 50)->default('department')->index()->comment('Loại đơn vị: faculty (khoa), department (phòng ban), center (trung tâm), division (bộ môn)');
            $table->foreignUuid('manager_user_id')->nullable()->constrained('users')->nullOnDelete()->comment('Trưởng đơn vị / Người phụ trách đơn vị');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái hoạt động');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['organization_id', 'unit_code']);
            $table->index(['organization_id', 'parent_unit_id', 'is_active'], 'org_units_org_parent_active_idx');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_units');
    }
};