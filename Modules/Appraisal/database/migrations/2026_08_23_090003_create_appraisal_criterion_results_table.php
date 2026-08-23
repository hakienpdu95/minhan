<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appraisal_criterion_results')) {
            return;
        }

        Schema::create('appraisal_criterion_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('form_id')->constrained('appraisal_forms')->cascadeOnDelete();
            $table->foreignUuid('criterion_id')->constrained('criteria')->cascadeOnDelete();
            $table->foreignUuid('competency_id')->constrained('competencies')->cascadeOnDelete();
            $table->foreignUuid('proficiency_level_id')->nullable()->constrained('proficiency_levels')->nullOnDelete();
            $table->unsignedTinyInteger('numeric_score')->nullable();
            $table->unsignedTinyInteger('confidence_level');
            $table->text('assessor_notes')->nullable();
            $table->boolean('is_insufficient_data')->default(false);
            $table->timestamps();

            $table->unique(['form_id', 'criterion_id']);
            $table->index('criterion_id');
            $table->index('competency_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_criterion_results');
    }
};
