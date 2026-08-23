<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('competencies')) {
            return;
        }

        Schema::create('competencies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('domain_id')->constrained('competency_domains')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name');
            $table->text('definition');
            $table->text('scope_and_exclusion')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['domain_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competencies');
    }
};
