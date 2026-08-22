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
        if (Schema::hasTable('evidence_files')) {
            return;
        }

        Schema::create('evidence_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('evidence_id')->constrained('evidences')->cascadeOnDelete();
            $table->string('original_file_name', 255);
            $table->string('storage_disk', 20)->default('local')->comment('Tên disk filesystem — local trong suốt vòng đời (quarantine + verified), khác prefix path');
            $table->string('file_path', 500);
            $table->string('mime_type', 150)->nullable()->comment('Định dạng thực tế sau khi kiểm tra Magic Bytes — null cho tới khi kiểm tra xong');
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('checksum', 64)->nullable()->comment('SHA-256 hex — null cho tới khi kiểm tra xong');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index('evidence_id');
            $table->index('checksum');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_files');
    }
};