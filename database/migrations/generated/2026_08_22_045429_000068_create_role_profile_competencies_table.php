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
        if (Schema::hasTable('role_profile_competencies')) {
            return;
        }

        Schema::create('role_profile_competencies', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('role_profile_id')->constrained('role_profiles')->cascadeOnDelete();
            $table->unsignedBigInteger('competency_id')->nullable();
            $table->string('competency_label');
            $table->unsignedTinyInteger('min_level');
            $table->unsignedTinyInteger('target_level');
            $table->boolean('is_mandatory')->default(true);
            $table->timestamps();
            

            // Indexes
            $table->index('role_profile_id');
            $table->index('competency_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('role_profile_competencies');
    }
};