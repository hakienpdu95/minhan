<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('role_profile_tasks')) {
            return;
        }

        Schema::create('role_profile_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('role_profile_id')->constrained('role_profiles')->cascadeOnDelete();
            $table->string('name');
            $table->string('frequency')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index('role_profile_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_profile_tasks');
    }
};
