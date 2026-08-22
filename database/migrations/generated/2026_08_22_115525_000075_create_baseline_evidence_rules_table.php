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
        if (Schema::hasTable('baseline_evidence_rules')) {
            return;
        }

        Schema::create('baseline_evidence_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('criterion_id')->constrained('criteria')->cascadeOnDelete();
            $table->string('evidence_type', 30)->comment('product|certificate|log|360_review');
            $table->string('description', 255)->nullable()->comment('Mô tả gợi ý');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index('criterion_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('baseline_evidence_rules');
    }
};