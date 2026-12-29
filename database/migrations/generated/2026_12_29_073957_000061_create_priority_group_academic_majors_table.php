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
        if (Schema::hasTable('priority_group_academic_majors')) {
            return;
        }

        Schema::create('priority_group_academic_majors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('priority_group_id')->constrained('priority_groups')->cascadeOnDelete();
            $table->foreignUuid('academic_major_id')->constrained('academic_majors')->cascadeOnDelete();
            $table->timestamps();
            

            // Indexes
            $table->unique(['priority_group_id', 'academic_major_id'], 'priority_group_academic_majors_unique');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('priority_group_academic_majors');
    }
};