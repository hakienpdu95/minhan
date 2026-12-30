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
        if (Schema::hasTable('role_profiles')) {
            return;
        }

        Schema::create('role_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('job_position_id')->constrained('job_positions')->restrictOnDelete();
            $table->string('version', 20);
            $table->string('status', 20)->default('draft');
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_to')->nullable();
            $table->text('responsibility_scope')->nullable();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['job_position_id', 'version']);
            $table->index(['organization_id', 'status']);
            $table->index(['job_position_id', 'status']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('role_profiles');
    }
};