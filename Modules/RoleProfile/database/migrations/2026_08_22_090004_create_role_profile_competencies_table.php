<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('role_profile_competencies')) {
            return;
        }

        Schema::create('role_profile_competencies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('role_profile_id')->constrained('role_profiles')->cascadeOnDelete();

            $table->foreignUuid('competency_id')->nullable();
            $table->string('competency_label');

            $table->unsignedTinyInteger('min_level');
            $table->unsignedTinyInteger('target_level');
            $table->boolean('is_mandatory')->default(true);
            $table->timestamps();

            $table->index('role_profile_id');
            $table->index('competency_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_profile_competencies');
    }
};
