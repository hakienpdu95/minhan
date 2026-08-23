<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('job_categories')) {
            return;
        }

        Schema::create('job_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')->nullable()->constrained('job_categories')->nullOnDelete();
            $table->unsignedTinyInteger('level_depth');
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['parent_id', 'level_depth']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_categories');
    }
};
