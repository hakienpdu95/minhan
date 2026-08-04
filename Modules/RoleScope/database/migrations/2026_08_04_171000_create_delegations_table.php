<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-RBAC-007/008 (GAP_ANALYSIS_v1.0.md §3.3 RBAC-03): ủy quyền tạm thời,
 * time-boxed, chỉ với quyền delegator thực sự có (SRS01-BR-013: không mở rộng
 * quyền gốc). KHÔNG thay đổi role gốc của delegatee — chỉ cấp quyền tạm qua
 * Gate::before (xem AppServiceProvider). Không cho delegate quyền admin hệ thống
 * (system.config, users.manage, roles.manage — xem CreateDelegationAction).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delegations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('delegator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('delegatee_id')->constrained('users')->restrictOnDelete();

            $table->json('permission_names')->comment('Subset của permission delegator có tại thời điểm tạo — SRS01-BR-013');
            $table->text('reason');
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->string('status', 20)->default('scheduled');

            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'delegatee_id', 'status'], 'idx_delegations_delegatee');
            $table->index(['organization_id', 'delegator_id'], 'idx_delegations_delegator');
        });

        DB::statement("ALTER TABLE delegations ADD CONSTRAINT chk_delegation_status CHECK (status IN ('scheduled','active','revoked','expired'))");
        DB::statement('ALTER TABLE delegations ADD CONSTRAINT chk_delegation_period CHECK (end_at > start_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('delegations');
    }
};
