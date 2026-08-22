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
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('job_position_id')->constrained('job_positions')->restrictOnDelete();
            $table->string('version', 20);
            $table->string('status', 20)->default('draft');
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_to')->nullable();
            $table->string('target_output')->nullable();
            $table->text('responsibility_scope')->nullable();
            $table->unsignedSmallInteger('review_cycle_months')->nullable()->comment('Chu kỳ rà soát hồ sơ (số tháng)');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete()->comment('Người phê duyệt phiên bản này');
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