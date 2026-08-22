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
        if (Schema::hasTable('evidence_criterion_mappings')) {
            return;
        }

        Schema::create('evidence_criterion_mappings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('evidence_id')->constrained('evidences')->cascadeOnDelete();
            $table->foreignUuid('criterion_id')->constrained('criteria')->cascadeOnDelete();
            $table->string('mapping_source', 20)->default('manual')->comment('manual|system');
            $table->decimal('relevance_score', 5, 2)->nullable()->comment('Mức độ liên quan minh chứng ↔ tiêu chí');
            $table->decimal('confidence_score', 5, 2)->nullable()->comment('Độ tin cậy của phép ánh xạ — để dành cho AI sau này');
            $table->string('status', 20)->default('draft')->comment('draft|confirmed|rejected');
            $table->timestamps();
            

            // Indexes
            $table->index('evidence_id');
            $table->index('criterion_id');
            $table->index('status');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_criterion_mappings');
    }
};