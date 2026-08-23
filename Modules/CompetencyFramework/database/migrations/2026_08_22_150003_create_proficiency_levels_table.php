<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('proficiency_levels')) {
            return;
        }

        Schema::create('proficiency_levels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('competency_id')->constrained('competencies')->cascadeOnDelete();
            $table->unsignedTinyInteger('level_value');
            $table->string('level_code', 10);
            $table->text('general_behavior');
            $table->text('autonomy_responsibility');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['competency_id', 'level_value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proficiency_levels');
    }
};
