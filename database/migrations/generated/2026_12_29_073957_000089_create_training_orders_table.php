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
        if (Schema::hasTable('training_orders')) {
            return;
        }

        Schema::create('training_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete()->comment('Doanh nghiệp đặt hàng');
            $table->foreignUuid('provider_id')->constrained('organizations')->restrictOnDelete()->comment('Cơ sở đào tạo nhận đơn');
            $table->unsignedInteger('quantity')->comment('Số lượng');
            $table->string('status', 20)->default('cho_duyet')->index()->comment('cho_duyet/da_nhan/tu_choi/da_huy/hoan_thanh');
            $table->foreignUuid('sent_by')->constrained('users')->restrictOnDelete()->comment('Người gửi');
            $table->foreignUuid('responded_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Người nhận hoặc từ chối, khác người gửi');
            $table->timestamp('responded_at')->nullable()->comment('Thời điểm trả lời');
            $table->string('response_note', 500)->nullable()->comment('Lời nhắn hoặc lý do từ chối');
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Người hủy');
            $table->string('closed_note', 500)->nullable()->comment('Lý do hủy');
            $table->foreignUuid('recruitment_demand_id')->constrained('recruitment_demands')->restrictOnDelete()->comment('Nhu cầu đã xác nhận làm căn cứ');
            $table->foreignUuid('period_id')->constrained('reporting_periods')->restrictOnDelete()->comment('Kỳ của nhu cầu');
            $table->foreignUuid('job_category_id')->constrained('job_categories')->restrictOnDelete()->comment('Nghề cần đào tạo');
            $table->foreignUuid('academic_major_id')->constrained('academic_majors')->restrictOnDelete()->comment('Ngành của cơ sở đào tạo');
            $table->date('needed_by')->nullable()->comment('Cần người trước ngày');
            $table->string('note', 500)->nullable()->comment('Yêu cầu của doanh nghiệp');
            $table->unsignedInteger('trained_quantity')->nullable()->comment('Số người đã đào tạo, ghi khi hoàn thành');
            $table->timestamps();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('training_orders');
    }
};