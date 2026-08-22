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
        if (Schema::hasTable('result_recommendations')) {
            return;
        }

        Schema::create('result_recommendations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('result_id')->constrained('assessment_results')->cascadeOnDelete();
            $table->string('recommendation_code', 100);
            $table->tinyInteger('priority')->default(1);
            $table->timestamps();
            

            // Indexes
            $table->unique(['result_id', 'recommendation_code']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('result_recommendations');
    }
};