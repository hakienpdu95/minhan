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
        if (Schema::hasTable('training_equipment')) {
            return;
        }

        Schema::create('training_equipment', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete()->comment('Cơ sở đào tạo');
            $table->foreignUuid('period_id')->constrained('reporting_periods')->restrictOnDelete()->comment('Kỳ báo cáo');
            $table->string('name', 255)->comment('Tên thiết bị');
            $table->foreignUuid('academic_major_id')->nullable()->constrained('academic_majors')->restrictOnDelete()->comment('Ngành dùng thiết bị (null = dùng chung)');
            $table->unsignedInteger('quantity')->comment('Số lượng hiện có');
            $table->unsignedInteger('usable_quantity')->nullable()->comment('Số còn sử dụng được (null = chưa kiểm kê)');
            $table->foreignUuid('data_source_id')->constrained('data_sources')->restrictOnDelete()->comment('Nguồn');
            $table->foreignUuid('import_batch_id')->nullable()->constrained('import_batches')->restrictOnDelete()->comment('Lô nạp gần nhất đã ghi dòng này');
            $table->foreignUuid('entered_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Người nhập hoặc sửa gần nhất');
            $table->string('status', 20)->default('cho_xac_nhan')->index()->comment('cho_xac_nhan/da_xac_nhan');
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Người xác nhận');
            $table->timestamp('confirmed_at')->nullable()->comment('Thời điểm xác nhận');
            $table->timestamps();
            

            // Indexes
            $table->unique(['organization_id', 'period_id', 'name'], 'training_equipment_natural_unique');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('training_equipment');
    }
};