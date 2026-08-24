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
        if (Schema::hasTable('evidence_security_scans')) {
            return;
        }

        Schema::create('evidence_security_scans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('evidence_file_id')->constrained('evidence_files')->cascadeOnDelete();
            $table->string('scan_provider', 50)->comment('VD: clamav — Phase 0 chưa có provider thật, xem docs/phan-he-thu-thap-v1.md §5.2');
            $table->string('scan_result', 20)->default('pending')->comment('pending|clean|infected|error|skipped_in_phase_0');
            $table->string('threat_signature', 255)->nullable()->comment('Tên loại mã độc nếu phát hiện infected');
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();
            

            // Indexes
            $table->index('evidence_file_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_security_scans');
    }
};