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
        if (Schema::hasTable('organization_types')) {
            return;
        }

        Schema::create('organization_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('name', 255)->index()->comment('Tên loại hình tổ chức (VD: Học viện/Trường đại học, Doanh nghiệp)');
            $table->string('code', 50)->unique()->index()->comment('Mã định danh loại hình (VD: UNIVERSITY, ENTERPRISE, COOPERATIVE)');
            $table->text('description')->nullable()->comment('Mô tả chức năng, vai trò của loại hình tổ chức');
            $table->foreignUuid('parent_type_id')->nullable()->constrained('organization_types')->nullOnDelete()->comment('Loại hình cha nếu có cấu trúc phân cấp');
            $table->smallInteger('level')->default(1)->index()->comment('Cấp bậc phân loại (1: Cấp tổ chức độc lập, 2: Cấp đơn vị trực thuộc)');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái hoạt động');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index(['parent_type_id', 'is_active']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_types');
    }
};