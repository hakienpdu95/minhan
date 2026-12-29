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
        if (Schema::hasTable('appraisal_assignments')) {
            return;
        }

        Schema::create('appraisal_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('cycle_id');
            $table->foreignUuid('subject_person_id');
            $table->foreignUuid('assessor_person_id');
            $table->foreignUuid('role_profile_id');
            $table->string('assessment_method', 20);
            $table->dateTime('due_date')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['cycle_id', 'subject_person_id', 'assessor_person_id', 'assessment_method'], 'appraisal_assignments_unique');
            $table->index('subject_person_id');
            $table->index('assessor_person_id');
            $table->index(['cycle_id', 'status']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_assignments');
    }
};