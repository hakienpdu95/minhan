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
        if (Schema::hasTable('job_positions')) {
            return;
        }

        Schema::create('job_positions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('job_category_id')->nullable()->constrained('job_categories')->nullOnDelete();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('sector_type', 20)->default('common')->comment('Phân loại môi trường: public_sector/private_sector/common — xem docs/phan-he-ho-so-vi-tri-v2-2-bo-sung-vt-viec-lam.md');
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status']);
            $table->index('sector_type');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('job_positions');
    }
};