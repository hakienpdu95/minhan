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
        if (Schema::hasTable('foreign_language_certificates')) {
            return;
        }

        Schema::create('foreign_language_certificates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 50)->unique()->index()->comment('Mã chứng chỉ chuẩn hóa (VD: TIENG_ANH_TOEFL_ITP)');
            $table->string('language', 50)->index()->comment('Môn Ngoại ngữ (VD: Tiếng Anh, Tiếng Pháp)');
            $table->string('certificate_name', 255)->comment('Tên chứng chỉ (VD: TOEFL ITP, IELTS)');
            $table->string('minimum_requirement', 255)->nullable()->comment('Yêu cầu điểm/bậc tối thiểu (VD: 450 điểm, 4.0 điểm, Đạt từ Bậc 3)');
            $table->string('issuing_authority', 500)->nullable()->comment('Đơn vị cấp chứng chỉ (Tổ chức khảo thí)');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái hoạt động');
            $table->timestamps();
            

            // Indexes
            $table->index(['language', 'is_active']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('foreign_language_certificates');
    }
};