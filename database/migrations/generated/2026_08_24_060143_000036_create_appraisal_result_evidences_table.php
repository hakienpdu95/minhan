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
        if (Schema::hasTable('appraisal_result_evidences')) {
            return;
        }

        Schema::create('appraisal_result_evidences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('criterion_result_id');
            $table->foreignUuid('mapping_id')->nullable();
            $table->text('justification_reason')->nullable();
            $table->timestamps();
            

            // Indexes
            $table->index('criterion_result_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_result_evidences');
    }
};