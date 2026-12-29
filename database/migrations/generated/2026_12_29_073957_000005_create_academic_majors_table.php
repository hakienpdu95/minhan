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
        if (Schema::hasTable('academic_majors')) {
            return;
        }

        Schema::create('academic_majors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 20)->comment('Mã ngành đào tạo (VD: 7140201, 8140201; GDNN 140201 — một mã dùng chung nhiều trình độ)');
            $table->string('name', 255)->comment('Tên ngành hoặc nhóm ngành');
            $table->enum('education_level', ['elementary', 'vocational_secondary', 'intermediate', 'college', 'bachelor', 'master', 'doctorate'])->default('bachelor')->index()->comment('Trình độ: elementary (Sơ cấp), vocational_secondary (Trung học nghề), intermediate (Trung cấp), college (Cao đẳng), bachelor (Đại học - mã 7), master (Thạc sĩ - mã 8), doctorate (Tiến sĩ - mã 9)');
            $table->tinyInteger('major_level')->default(3)->index()->comment('Cấp độ phân loại: 1 (Nhóm cấp 1 - 3 số), 2 (Nhóm cấp 2 - 5 số), 3 (Ngành cấp 3 - 7 số)');
            $table->string('effective_info', 255)->nullable()->comment('Thông tin hiệu lực áp dụng (nếu có ghi chú từ Bộ)');
            $table->text('note')->nullable()->comment('Ghi chú thêm về sự thay đổi, chuyển đổi mã ngành');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái sử dụng');
            $table->timestamps();
            

            // Indexes
            $table->unique(['education_level', 'code']);
            $table->index(['education_level', 'major_level']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_majors');
    }
};