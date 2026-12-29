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
        if (Schema::hasTable('indicator_values')) {
            return;
        }

        Schema::create('indicator_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('indicator_id')->constrained('indicators')->restrictOnDelete()->comment('Chỉ tiêu');
            $table->foreignUuid('period_id')->constrained('reporting_periods')->restrictOnDelete()->comment('Kỳ báo cáo');
            $table->char('province_code', 2)->comment('Tỉnh');
            $table->foreign('province_code')->references('province_code')->on('provinces')->restrictOnDelete();
            $table->string('dimension_type', 30)->default('total')->comment('Chiều phân tổ: total/industry_sector/growth_region...');
            $table->string('dimension_key', 50)->default('total')->comment('Giá trị phân tổ (VD: mã ngành C)');
            $table->decimal('numerator', 18, 4)->comment('Tử số, hoặc giá trị tuyệt đối');
            $table->decimal('denominator', 18, 4)->nullable()->comment('Mẫu số (> 0), null với giá trị tuyệt đối');
            $table->foreignUuid('data_source_id')->constrained('data_sources')->restrictOnDelete()->comment('Nguồn');
            $table->foreignUuid('import_batch_id')->nullable()->constrained('import_batches')->restrictOnDelete()->comment('Lô nạp');
            $table->timestamps();
            

            // Indexes
            $table->unique(['indicator_id', 'period_id', 'province_code', 'dimension_type', 'dimension_key'], 'indicator_values_natural_unique');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('indicator_values');
    }
};