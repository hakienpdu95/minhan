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
        if (Schema::hasTable('criteria')) {
            return;
        }

        Schema::create('criteria', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('proficiency_level_id')->constrained('proficiency_levels')->cascadeOnDelete();
            $table->string('name', 255)->nullable()->comment('Tên tiêu chí ngắn gọn — để trống nếu chỉ là 1 chỉ báo vi mô');
            $table->text('description')->comment('Điều kiện đạt / biểu hiện quan sát được');
            $table->boolean('is_critical')->default(false)->comment('Chỉ báo bắt buộc (Critical fail) hay không');
            $table->unsignedInteger('sort_order')->nullable();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index(['proficiency_level_id', 'sort_order']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('criteria');
    }
};