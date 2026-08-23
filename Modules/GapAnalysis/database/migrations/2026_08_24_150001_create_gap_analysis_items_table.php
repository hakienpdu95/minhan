<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gap_analysis_items')) {
            return;
        }

        Schema::create('gap_analysis_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('gap_analysis_id')->constrained('gap_analyses')->cascadeOnDelete();
            $table->foreignUuid('role_profile_competency_id')->constrained('role_profile_competencies')->restrictOnDelete();
            $table->foreignUuid('current_snapshot_id')->nullable()->constrained('twin_snapshots')->nullOnDelete();
            $table->string('gap_category', 20);
            $table->decimal('numeric_gap', 5, 2)->nullable();
            $table->string('confidence_status', 20)->nullable();
            $table->timestamps();

            $table->index('gap_analysis_id');
            $table->index('gap_category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gap_analysis_items');
    }
};
