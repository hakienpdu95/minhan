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
        if (Schema::hasTable('gap_analysis_items')) {
            return;
        }

        Schema::create('gap_analysis_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('gap_analysis_id');
            $table->foreignUuid('role_profile_competency_id');
            $table->foreignUuid('current_snapshot_id')->nullable();
            $table->string('gap_category', 20);
            $table->decimal('numeric_gap', 5, 2)->nullable();
            $table->string('confidence_status', 20)->nullable();
            $table->timestamps();
            

            // Indexes
            $table->index('gap_analysis_id');
            $table->index('gap_category');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('gap_analysis_items');
    }
};