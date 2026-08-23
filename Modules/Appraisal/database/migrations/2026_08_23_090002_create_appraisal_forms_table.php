<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appraisal_forms')) {
            return;
        }

        Schema::create('appraisal_forms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('assignment_id')->unique()->constrained('appraisal_assignments')->cascadeOnDelete();
            $table->foreignUuid('framework_version_id')->constrained('competency_frameworks')->restrictOnDelete();
            $table->text('overall_comments')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_forms');
    }
};
