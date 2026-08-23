<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gap_missing_requirements')) {
            return;
        }

        Schema::create('gap_missing_requirements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('gap_analysis_item_id')->constrained('gap_analysis_items')->cascadeOnDelete();
            $table->string('missing_type', 20)->default('failed_criterion');
            $table->foreignUuid('criterion_id')->constrained('criteria')->restrictOnDelete();
            $table->string('description', 255);
            $table->timestamps();

            $table->index('gap_analysis_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gap_missing_requirements');
    }
};
