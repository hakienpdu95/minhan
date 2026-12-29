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
        if (Schema::hasTable('recruitment_demands')) {
            return;
        }

        Schema::create('recruitment_demands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete()->comment('Đơn vị tuyển dụng');
            $table->foreignUuid('job_category_id')->constrained('job_categories')->restrictOnDelete()->comment('Nghề cấp 4-5');
            $table->char('ward_code', 5)->comment('Xã/phường nơi làm việc');
            $table->foreign('ward_code')->references('ward_code')->on('wards')->restrictOnDelete();
            $table->foreignUuid('period_id')->constrained('reporting_periods')->restrictOnDelete()->comment('Kỳ báo cáo');
            $table->unsignedInteger('quantity')->comment('Số người cần tuyển (> 0)');
            $table->unsignedInteger('salary_min')->nullable()->comment('Lương dự kiến từ (đồng/tháng)');
            $table->unsignedInteger('salary_max')->nullable()->comment('Lương dự kiến đến (đồng/tháng)');
            $table->string('min_qualification_level', 30)->nullable()->comment('Trình độ tối thiểu');
            $table->string('required_skills', 500)->nullable()->comment('Yêu cầu kỹ năng, dạng chữ vì chưa có khung kỹ năng');
            $table->date('needed_by')->nullable()->index()->comment('Thời điểm cần người');
            $table->string('status', 20)->default('du_kien')->index()->comment('du_kien/da_xac_nhan/huy');
            $table->foreignUuid('entered_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Người nhập hoặc sửa số lượng gần nhất (null = nạp bằng lệnh)');
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Người xác nhận');
            $table->timestamp('confirmed_at')->nullable()->comment('Thời điểm xác nhận');
            $table->foreignUuid('data_source_id')->constrained('data_sources')->restrictOnDelete()->comment('Nguồn');
            $table->foreignUuid('import_batch_id')->nullable()->constrained('import_batches')->restrictOnDelete()->comment('Lô nạp gần nhất đã ghi dòng này');
            $table->timestamps();
            

            // Indexes
            $table->unique(['organization_id', 'job_category_id', 'ward_code', 'period_id'], 'recruitment_demands_natural_unique');
            $table->index(['period_id', 'status']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_demands');
    }
};