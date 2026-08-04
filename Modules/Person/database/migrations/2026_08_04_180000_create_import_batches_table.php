<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-OPS-001 (GAP_ANALYSIS_v1.0.md §3.3 OPS-01): staging -> validate ->
 * preview -> commit, idempotency-key, reconciliation report. Import hiện tại
 * (FastExcel ở BusinessProject Discovery) validate+create trong 1 pass, không
 * tách staging/preview/idempotency — bảng này tổng quát hóa cho Person import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();

            $table->string('import_type', 30)->default('persons');
            $table->string('idempotency_key', 64)->comment('sha256(file_contents + org_id + type) — chặn import trùng file');
            $table->string('file_name', 255);
            $table->string('status', 20)->default('uploaded');

            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('committed_rows')->default(0);

            $table->json('staging_rows')->nullable()->comment('Rows đã parse+validate, giữ đến khi commit — xoá sau commit để tránh phình JSON');
            $table->json('error_report')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'idempotency_key'], 'uq_import_batch_idempotency');
            $table->index(['organization_id', 'status'], 'idx_import_batches_status');
        });

        DB::statement("ALTER TABLE import_batches ADD CONSTRAINT chk_import_batch_status CHECK (status IN ('uploaded','validated','committing','completed','partial','failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
