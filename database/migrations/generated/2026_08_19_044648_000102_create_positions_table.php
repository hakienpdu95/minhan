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
        if (Schema::hasTable('positions')) {
            return;
        }

        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('job_title_id')->nullable()->constrained('job_titles')->nullOnDelete();
            $table->unsignedBigInteger('manager_position_id')->nullable();
            $table->string('code', 50);
            $table->string('title', 255)->comment('Tên hiển thị vị trí — mặc định lấy từ job_title.name, cho phép override');
            $table->unsignedSmallInteger('headcount')->default(1);
            $table->string('status', 20)->default('draft');
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['organization_id', 'code'], 'uq_position_code');
            $table->index(['organization_id', 'department_id'], 'idx_positions_dept');
            $table->index(['organization_id', 'status'], 'idx_positions_status');
            $table->index('manager_position_id', 'idx_positions_manager');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('positions');
    }
};