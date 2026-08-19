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
        if (Schema::hasTable('export_requests')) {
            return;
        }

        Schema::create('export_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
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
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index(['organization_id', 'status'], 'idx_export_requests_status');
            $table->index(['scope_type', 'scope_id'], 'idx_export_requests_scope');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('export_requests');
    }
};