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
        if (Schema::hasTable('indicators')) {
            return;
        }

        Schema::create('indicators', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 20)->unique()->comment('Mã chỉ tiêu (VD: HPI01)');
            $table->string('name', 255)->comment('Tên chỉ tiêu');
            $table->string('group_name', 255)->comment('Nhóm chỉ số');
            $table->string('unit', 30)->nullable()->comment('Đơn vị tính');
            $table->string('baseline_text', 255)->nullable()->comment('Hiện trạng, chép nguyên văn từ văn bản');
            $table->unsignedSmallInteger('baseline_year')->nullable()->comment('Năm nền (null khi chưa chốt)');
            $table->string('target_text', 255)->nullable()->comment('Mục tiêu, chép nguyên văn từ văn bản');
            $table->unsignedSmallInteger('target_year')->nullable()->comment('Năm mục tiêu');
            $table->string('legal_basis', 255)->comment('Văn bản căn cứ');
            $table->string('lead_agency', 255)->nullable()->comment('Cơ quan chủ trì (null khi chưa phân công)');
            $table->string('calculation', 20)->nullable()->comment('absolute/ratio/index — null khi chưa duyệt công thức');
            $table->decimal('multiplier', 18, 4)->default(1)->comment('Hệ số nhân kết quả (100 với tỷ lệ phần trăm)');
            $table->text('numerator_definition')->nullable()->comment('Định nghĩa tử số');
            $table->text('denominator_definition')->nullable()->comment('Định nghĩa mẫu số');
            $table->string('formula_approved_basis', 255)->nullable()->comment('Văn bản phê duyệt công thức — null thì chưa được ghi giá trị');
            $table->boolean('is_active')->default(true)->comment('Trạng thái sử dụng');
            $table->timestamps();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('indicators');
    }
};