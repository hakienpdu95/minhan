<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-OPS-002 (GAP_ANALYSIS_v1.0.md §3.3 OPS-02): export dữ liệu nhạy cảm
 * (Deployment target/project) phải qua approval (SoD — người phê duyệt khác
 * người yêu cầu), file có watermark, link tải có expiry + ký (signed URL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();

            $table->string('scope_type', 20);
            $table->unsignedBigInteger('scope_id');
            $table->string('scope_label', 255);

            $table->json('selected_sources');
            $table->json('label_map');
            $table->text('reason')->nullable()->comment('Lý do requester nêu khi xin xuất dữ liệu nhạy cảm');

            $table->string('status', 20)->default('requested');

            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->string('file_disk', 20)->nullable();
            $table->string('file_path', 255)->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('downloaded_at')->nullable();
            $table->unsignedInteger('download_count')->default(0);

            $table->softDeletes();
            $table->timestamps();

            $table->index(['organization_id', 'status'], 'idx_export_requests_status');
            $table->index(['scope_type', 'scope_id'], 'idx_export_requests_scope');
        });

        DB::statement("ALTER TABLE export_requests ADD CONSTRAINT chk_export_request_status CHECK (status IN ('requested','approved','rejected','generating','ready','downloaded','expired','failed'))");
        DB::statement("ALTER TABLE export_requests ADD CONSTRAINT chk_export_request_scope_type CHECK (scope_type IN ('target','project'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('export_requests');
    }
};
