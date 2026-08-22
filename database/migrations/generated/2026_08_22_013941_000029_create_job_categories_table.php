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
        if (Schema::hasTable('job_categories')) {
            return;
        }

        Schema::create('job_categories', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('parent_id')->nullable()->constrained('job_categories')->nullOnDelete();
            $table->unsignedTinyInteger('level_depth');
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index(['parent_id', 'level_depth']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('job_categories');
    }
};