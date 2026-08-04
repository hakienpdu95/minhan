<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-ID-006/007 (GAP_ANALYSIS_v1.0.md §3.3 ID-04): person <-> position,
 * tách khỏi `employees` (hiện gắn branch/department/job_title trực tiếp trên
 * bảng employees, không có type/FTE/primary/start-end riêng). Chống overlap
 * 2 primary assignment cùng thời điểm — enforce ở Action (DB không tự làm được
 * "no 2 active primary" qua UNIQUE INDEX vì cần điều kiện theo effective period).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->constrained('persons')->restrictOnDelete();
            $table->foreignId('position_id')->constrained('positions')->restrictOnDelete();

            $table->string('type', 20)->default('full_time');
            $table->decimal('fte', 3, 2)->default(1.00)->comment('0.01-1.00 — full-time equivalent');
            $table->boolean('is_primary')->default(true);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('draft');
            $table->text('retroactive_reason')->nullable()->comment('SRS01-BR-021: bắt buộc nếu start_date ở quá khứ tại thời điểm tạo');

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'person_id'], 'idx_assignments_person');
            $table->index(['organization_id', 'position_id'], 'idx_assignments_position');
            $table->index(['organization_id', 'status'], 'idx_assignments_status');
        });

        DB::statement("ALTER TABLE assignments ADD CONSTRAINT chk_assignment_type CHECK (type IN ('full_time','part_time','contract','intern'))");
        DB::statement("ALTER TABLE assignments ADD CONSTRAINT chk_assignment_status CHECK (status IN ('draft','scheduled','active','ended','cancelled'))");
        DB::statement('ALTER TABLE assignments ADD CONSTRAINT chk_assignment_fte CHECK (fte > 0 AND fte <= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('assignments');
    }
};
