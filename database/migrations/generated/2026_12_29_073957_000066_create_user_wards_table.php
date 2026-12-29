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
        if (Schema::hasTable('user_wards')) {
            return;
        }

        Schema::create('user_wards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('ward_code', 5);
            $table->foreign('ward_code')->references('ward_code')->on('wards')->restrictOnDelete();
            $table->timestamps();
            

            // Indexes
            $table->unique(['user_id', 'ward_code']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('user_wards');
    }
};