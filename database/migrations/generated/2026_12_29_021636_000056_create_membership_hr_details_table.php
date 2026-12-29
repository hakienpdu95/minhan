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
        if (Schema::hasTable('membership_hr_details')) {
            return;
        }

        Schema::create('membership_hr_details', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('membership_id');
            $table->string('hr_status', 20)->default('active');
            $table->string('department', 50)->nullable();
            $table->timestamp('left_at')->nullable();
            $table->string('exit_reason', 50)->nullable();
            $table->string('exit_initiated_by', 20)->nullable();
            $table->string('job_title_at_exit', 200)->nullable();
            $table->string('department_at_exit', 200)->nullable();
            $table->string('role_at_exit', 50)->nullable();
            $table->boolean('account_was_org_created')->default(false);
            $table->date('contract_end_date')->nullable();
            $table->timestamp('auto_suspended_at')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('effective_left_at')->nullable();
            $table->timestamp('offboarded_at')->nullable();
            $table->unsignedSmallInteger('late_offboard_gap_days')->nullable();
            $table->timestamps();
            

            // Indexes
            $table->index('hr_status');
            $table->index('contract_end_date');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_hr_details');
    }
};