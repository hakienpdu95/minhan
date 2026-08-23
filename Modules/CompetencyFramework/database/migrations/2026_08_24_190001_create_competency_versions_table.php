<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('competency_versions')) {
            return;
        }

        Schema::create('competency_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('competency_id')->constrained('competencies')->cascadeOnDelete();
            $table->string('version_number', 20);
            $table->string('name');
            $table->text('definition');
            $table->text('scope_and_exclusion')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_to')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['competency_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competency_versions');
    }
};
