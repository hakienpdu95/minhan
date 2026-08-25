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
        if (Schema::hasTable('organization_relationship_types')) {
            return;
        }

        Schema::create('organization_relationship_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('type_code', 50)->unique()->index()->comment('Mã loại quan hệ (VD: LEARNER, LECTURER, EMPLOYEE, INTERN, EXPERT)');
            $table->string('name', 255)->comment('Tên loại quan hệ hiển thị (VD: Sinh viên/Người học, Giảng viên, Nhân viên)');
            $table->text('description')->nullable()->comment('Mô tả đặc quyền hoặc tính chất của mối quan hệ này');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái áp dụng');
            $table->timestamps();
            $table->softDeletes();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_relationship_types');
    }
};