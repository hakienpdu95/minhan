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
        if (Schema::hasTable('recruitment_demand_competencies')) {
            return;
        }

        Schema::create('recruitment_demand_competencies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('demand_id')->constrained('recruitment_demands')->cascadeOnDelete();
            $table->foreignUuid('competency_id')->constrained('competencies')->restrictOnDelete();
            $table->unsignedTinyInteger('min_level')->nullable()->comment('Mức tối thiểu chép từ hồ sơ vị trí của nghề (null = nghề chưa quy định)');
            $table->timestamps();
            

            // Indexes
            $table->unique(['demand_id', 'competency_id'], 'recruitment_demand_competency_unique');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_demand_competencies');
    }
};