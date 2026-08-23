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
        if (Schema::hasTable('appraisal_criterion_results')) {
            return;
        }

        Schema::create('appraisal_criterion_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('form_id');
            $table->foreignUuid('criterion_id');
            $table->foreignUuid('competency_id');
            $table->foreignUuid('proficiency_level_id')->nullable();
            $table->unsignedTinyInteger('numeric_score')->nullable();
            $table->unsignedTinyInteger('confidence_level');
            $table->text('assessor_notes')->nullable();
            $table->boolean('is_insufficient_data')->default(false);
            $table->timestamps();
            

            // Indexes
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