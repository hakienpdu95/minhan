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
        if (Schema::hasTable('import_batches')) {
            return;
        }

        Schema::create('import_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('data_source_id')->constrained('data_sources')->restrictOnDelete()->comment('Nguồn');
            $table->foreignUuid('period_id')->nullable()->constrained('reporting_periods')->restrictOnDelete()->comment('Kỳ báo cáo (null với danh mục không theo kỳ)');
            $table->string('dataset', 50)->index()->comment('Loại dữ liệu nạp (VD: recruitment_demands)');
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete()->comment('Tổ chức có số liệu trong lô (null = file gồm nhiều tổ chức)');
            $table->string('file_name', 255)->comment('Tên file gốc');
            $table->char('checksum', 64)->comment('SHA-256 nội dung file');
            $table->char('idempotency_key', 64)->unique()->comment('SHA-256 của nguồn + loại + kỳ + checksum: cùng một file chỉ có một lô');
            $table->date('cutoff_date')->comment('Ngày chốt số liệu của nguồn');
            $table->string('status', 30)->index()->comment('processing/completed/completed_with_errors/failed');
            $table->unsignedInteger('rows_received')->default(0)->comment('Số dòng nhận');
            $table->unsignedInteger('rows_created')->default(0)->comment('Số dòng tạo mới');
            $table->unsignedInteger('rows_updated')->default(0)->comment('Số dòng cập nhật');
            $table->unsignedInteger('rows_duplicate')->default(0)->comment('Số dòng trùng, không đổi gì');
            $table->unsignedInteger('rows_error')->default(0)->comment('Số dòng lỗi');
            $table->json('errors')->nullable()->comment('Số dòng và lý do lỗi (tối đa 200), không chứa nội dung dòng');
            $table->foreignUuid('imported_by')->nullable()->constrained('users')->nullOnDelete()->comment('Người nạp (null = chạy từ dòng lệnh)');
            $table->timestamp('finished_at')->nullable()->comment('Thời điểm kết thúc');
            $table->timestamps();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};