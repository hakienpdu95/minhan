<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail thuần, append-only — không có updated_at/soft-delete (giống
 * Modules/Deployment/app/Models/DeploymentLog.php). Một OpenDecision có thể có
 * nhiều entries theo thời gian (quyết định lại/supersede) — không sửa/xóa entry cũ,
 * đúng nguyên tắc audit_events append-only mà GAP_ANALYSIS §3.2/§7 (OPS-03) yêu cầu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('decision_log_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('open_decision_id')->constrained('open_decisions')->restrictOnDelete();

            $table->text('chosen_option');
            $table->text('rationale')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at');

            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'open_decision_id'], 'idx_decision_log_entries_decision');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decision_log_entries');
    }
};
