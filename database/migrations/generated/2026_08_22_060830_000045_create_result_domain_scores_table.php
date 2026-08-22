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
        if (Schema::hasTable('result_domain_scores')) {
            return;
        }

        Schema::create('result_domain_scores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('result_id')->constrained('assessment_results')->cascadeOnDelete();
            $table->string('domain_code', 50);
            $table->integer('raw_score');
            $table->decimal('normalized_score', 5, 2);
            $table->timestamps();
            

            // Indexes
            $table->unique(['result_id', 'domain_code']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('result_domain_scores');
    }
};