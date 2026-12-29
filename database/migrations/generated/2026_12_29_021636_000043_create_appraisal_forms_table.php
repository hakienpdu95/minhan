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
        if (Schema::hasTable('appraisal_forms')) {
            return;
        }

        Schema::create('appraisal_forms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('assignment_id');
            $table->foreignUuid('framework_version_id');
            $table->text('overall_comments')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index('status');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_forms');
    }
};