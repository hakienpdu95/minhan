<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appraisal_result_evidences')) {
            return;
        }

        Schema::create('appraisal_result_evidences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('criterion_result_id')->constrained('appraisal_criterion_results')->cascadeOnDelete();
            $table->foreignUuid('mapping_id')->nullable()->constrained('evidence_criterion_mappings')->nullOnDelete();
            $table->text('justification_reason')->nullable();
            $table->timestamps();

            $table->index('criterion_result_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_result_evidences');
    }
};
