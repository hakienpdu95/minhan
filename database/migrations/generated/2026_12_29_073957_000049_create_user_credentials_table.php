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
        if (Schema::hasTable('user_credentials')) {
            return;
        }

        Schema::create('user_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete()->comment('ID của người dùng sở hữu văn bằng/chứng chỉ');
            $table->enum('credential_type', ['diploma', 'certificate'])->default('diploma')->index()->comment('Loại giấy tờ: diploma (Văn bằng tốt nghiệp), certificate (Chứng chỉ ngắn hạn)');
            $table->string('name', 255)->comment('Tên văn bằng/chứng chỉ (VD: Bằng Cử nhân, Chứng chỉ Ứng dụng CNTT cơ bản)');
            $table->string('major', 255)->nullable()->comment('Ngành/Chuyên ngành đào tạo (nếu có)');
            $table->foreignUuid('academic_major_id')->nullable()->constrained('academic_majors')->nullOnDelete()->comment('Ngành theo danh mục; cột major giữ nguyên chữ in trên bằng');
            $table->string('issuer_name', 255)->comment('Tên cơ quan/trường cấp bằng (VD: Đại học Công đoàn)');
            $table->foreignUuid('university_id')->nullable()->constrained('universities')->nullOnDelete()->comment('Trường cấp theo danh mục; cột issuer_name giữ nguyên chữ in trên bằng');
            $table->string('training_form', 100)->nullable()->comment('Hệ/Hình thức đào tạo (VD: Chính quy, Vừa làm vừa học)');
            $table->year('graduation_year')->nullable()->comment('Năm tốt nghiệp (Dành cho văn bằng)');
            $table->string('classification', 50)->nullable()->comment('Xếp loại/Hạng tốt nghiệp (VD: Giỏi, Khá, Xuất sắc)');
            $table->string('result_summary', 500)->nullable()->comment('Ghi chú điểm số/kết quả dạng text (VD: Điểm trắc nghiệm: 8, Thực hành: 7.5)');
            $table->date('issue_date')->index()->comment('Ngày tháng năm cấp văn bằng/chứng chỉ');
            $table->string('certificate_number', 100)->index()->comment('Số hiệu bằng/chứng chỉ (Mã số in đỏ trên phôi)');
            $table->string('registry_number', 100)->index()->comment('Số vào sổ gốc cấp bằng/chứng chỉ');
            $table->enum('status', ['valid', 'reissued', 'revoked'])->default('valid')->index()->comment('Tình trạng: valid (Hợp lệ), reissued (Đã cấp lại), revoked (Bị thu hồi/hủy bỏ)');
            $table->timestamps();
            

            // Indexes
            $table->unique(['certificate_number', 'registry_number']);
            $table->index(['user_id', 'credential_type', 'status']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('user_credentials');
    }
};