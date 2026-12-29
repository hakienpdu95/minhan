<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Hồ sơ vị trí chứa trọn bản mô tả công việc, và danh sách điểm cần rà soát của từng hồ sơ. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('role_profiles', 'job_description')) {
            Schema::table('role_profiles', function (Blueprint $table) {
                $table->json('job_description')->nullable()->comment('Các mục của bản mô tả công việc, khóa theo RoleProfile::SECTIONS');
                $table->string('source_reference', 500)->nullable()->comment('Văn bản nguồn và số trang');
            });
        }
        if (! Schema::hasColumn('role_profile_tasks', 'expected_output')) {
            Schema::table('role_profile_tasks', function (Blueprint $table) {
                $table->text('expected_output')->nullable()->comment('Mục tiêu, kết quả đầu ra');
                $table->text('evaluation_criteria')->nullable()->comment('Tiêu chí đánh giá hoàn thành công việc');
            });
        }
        if (! Schema::hasTable('role_profile_issues')) {
            Schema::create('role_profile_issues', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('role_profile_id')->constrained('role_profiles')->cascadeOnDelete();
                $table->string('issue_key', 20)->index()->comment('Cùng mã là cùng một lỗi lặp ở nhiều hồ sơ');
                $table->string('field', 100)->nullable()->comment('Trường sửa được ngay; trống là phải sửa tay');
                $table->string('location')->comment('Chỗ có lỗi trong văn bản, để người đọc');
                $table->string('source_page', 20)->nullable()->comment('Trang trong văn bản nguồn');
                $table->string('severity', 20)->comment('high, medium, low');
                $table->string('kind', 100)->comment('Loại lỗi');
                $table->text('note')->comment('Nhận xét');
                $table->text('original_text')->nullable()->comment('Đoạn nguyên văn');
                $table->text('suggestion')->nullable()->comment('Gợi ý sửa, không tự áp dụng');
                $table->string('status', 20)->default('open')->comment('open, kept, changed');
                $table->text('new_text')->nullable()->comment('Nội dung đã thay vào');
                $table->string('resolution_note', 500)->nullable()->comment('Căn cứ hoặc ghi chú khi xử lý');
                $table->foreignUuid('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('resolved_at')->nullable()->comment('Thời điểm xử lý');
                $table->timestamps();
                $table->index(['role_profile_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('role_profile_issues');
        Schema::table('role_profile_tasks', fn (Blueprint $table) => $table->dropColumn(['expected_output', 'evaluation_criteria']));
        Schema::table('role_profiles', fn (Blueprint $table) => $table->dropColumn(['job_description', 'source_reference']));
    }
};
