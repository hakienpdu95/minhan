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
        if (Schema::hasTable('priority_group_industry_sectors')) {
            return;
        }

        Schema::create('priority_group_industry_sectors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('priority_group_id')->constrained('priority_groups')->cascadeOnDelete();
            $table->foreignUuid('industry_sector_id')->constrained('industry_sectors')->cascadeOnDelete();
            $table->timestamps();
            

            // Indexes
            $table->unique(['priority_group_id', 'industry_sector_id'], 'priority_group_industry_sectors_unique');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('priority_group_industry_sectors');
    }
};