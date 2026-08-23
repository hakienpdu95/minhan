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
        if (Schema::hasTable('framework_competencies')) {
            return;
        }

        Schema::create('framework_competencies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('framework_version_id');
            $table->foreignUuid('competency_version_id');
            $table->foreignUuid('required_level_id')->nullable();
            $table->decimal('weight', 5, 2)->nullable();
            $table->boolean('is_mandatory')->default(true);
            $table->unsignedInteger('sort_order')->nullable();
            $table->timestamps();
            

            // Indexes
            $table->unique(['framework_version_id', 'competency_version_id'], 'framework_competencies_fw_comp_unique');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('framework_competencies');
    }
};