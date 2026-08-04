<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-STR-005/006 (GAP_ANALYSIS_v1.0.md §3.3 STR-03): Position = 1 vị trí
 * công việc cụ thể trong 1 department (có headcount, effective_period), khác
 * job_titles (catalog chức danh dùng chung toàn tổ chức, không có headcount).
 * manager_position_id self-ref — chống cycle qua App\Shared\Tree\PreventsCycles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('job_title_id')->nullable()->constrained('job_titles')->nullOnDelete();
            $table->unsignedBigInteger('manager_position_id')->nullable();

            $table->string('code', 50);
            $table->string('title', 255)->comment('Tên hiển thị vị trí — mặc định lấy từ job_title.name, cho phép override');
            $table->unsignedSmallInteger('headcount')->default(1);
            $table->string('status', 20)->default('draft');
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code'], 'uq_position_code');
            $table->index(['organization_id', 'department_id'], 'idx_positions_dept');
            $table->index(['organization_id', 'status'], 'idx_positions_status');
            $table->index('manager_position_id', 'idx_positions_manager');
        });

        DB::statement('ALTER TABLE positions ADD CONSTRAINT fk_positions_manager FOREIGN KEY (manager_position_id) REFERENCES positions(id) ON DELETE SET NULL');
        DB::statement("ALTER TABLE positions ADD CONSTRAINT chk_position_status CHECK (status IN ('draft','active','archived'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('positions');
    }
};
