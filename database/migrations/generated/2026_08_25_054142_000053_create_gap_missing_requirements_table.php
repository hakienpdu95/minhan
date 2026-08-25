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
        if (Schema::hasTable('gap_missing_requirements')) {
            return;
        }

        Schema::create('gap_missing_requirements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('gap_analysis_item_id');
            $table->string('missing_type', 20)->default('failed_criterion');
            $table->foreignUuid('criterion_id');
            $table->string('description', 255);
            $table->timestamps();
            

            // Indexes
            $table->index('gap_analysis_item_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('gap_missing_requirements');
    }
};