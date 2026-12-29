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
        if (Schema::hasTable('user_industrial_zones')) {
            return;
        }

        Schema::create('user_industrial_zones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('industrial_zone_id')->constrained('industrial_zones')->restrictOnDelete();
            $table->timestamps();
            

            // Indexes
            $table->unique(['user_id', 'industrial_zone_id']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('user_industrial_zones');
    }
};