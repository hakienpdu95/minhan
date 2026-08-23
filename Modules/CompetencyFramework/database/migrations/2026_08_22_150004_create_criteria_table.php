<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('criteria')) {
            return;
        }

        Schema::create('criteria', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('proficiency_level_id')->constrained('proficiency_levels')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->text('description');
            $table->boolean('is_critical')->default(false);
            $table->unsignedInteger('sort_order')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['proficiency_level_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('criteria');
    }
};
