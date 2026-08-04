<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Open Decision Register — spec/thuchoc/GAP_ANALYSIS_v1.0.md §2.2.
 *
 * Mỗi hàng là 1 mục OPEN-* (hệ thống/IAM/COMP). Bản thân bảng này không lưu
 * quyết định — trạng thái "decided" chỉ được set khi có >=1 decision_log_entries
 * (xem RecordDecisionAction). Giữ tách bạch Register (câu hỏi) và Log (quyết định)
 * đúng nguyên tắc CQRS-lite + "version everything" của Technical System Description §2.3.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('open_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();

            $table->string('code', 30);
            $table->string('register_source', 20);
            $table->text('question');
            $table->json('options')->nullable();
            $table->string('owner_label', 150)->nullable();
            $table->string('deadline_label', 100)->nullable();
            $table->string('priority_band', 20);
            $table->string('blocked_work_items', 255)->nullable();
            $table->string('status', 20)->default('open');
            $table->string('source_doc_ref', 150)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code'], 'uq_open_decision_code');
            $table->index(['organization_id', 'status'], 'idx_open_decisions_status');
            $table->index(['organization_id', 'priority_band'], 'idx_open_decisions_priority_band');
        });

        DB::statement("ALTER TABLE open_decisions ADD CONSTRAINT chk_open_decision_source CHECK (register_source IN ('system','iam','comp'))");
        DB::statement("ALTER TABLE open_decisions ADD CONSTRAINT chk_open_decision_priority_band CHECK (priority_band IN ('sprint_0','phase_1','phase_2','before_pilot','sau_core'))");
        DB::statement("ALTER TABLE open_decisions ADD CONSTRAINT chk_open_decision_status CHECK (status IN ('open','decided','superseded'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('open_decisions');
    }
};
