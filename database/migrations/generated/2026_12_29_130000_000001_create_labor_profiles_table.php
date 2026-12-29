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
        if (Schema::hasTable('labor_profiles')) {
            return;
        }

        Schema::create('labor_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('person_id')->constrained('persons')->restrictOnDelete()->comment('Không cho xóa người đang có số liệu');
            $table->foreignUuid('period_id')->constrained('reporting_periods')->restrictOnDelete()->comment('Kỳ báo cáo');
            $table->unsignedSmallInteger('birth_year')->nullable()->comment('Năm sinh');
            $table->string('ethnicity_code', 10)->nullable()->comment('Mã dân tộc — dữ liệu nhạy cảm');
            $table->boolean('is_disabled')->nullable()->comment('Khuyết tật (null = chưa hỏi) — dữ liệu nhạy cảm');
            $table->string('employment_status', 20)->nullable()->index()->comment('employed/unemployed/inactive');
            $table->string('formality', 20)->nullable()->comment('formal/informal, chỉ có khi đang làm việc');
            $table->boolean('is_grassroots_official')->nullable()->comment('Cán bộ cơ sở (null = chưa hỏi)');
            $table->uuid('source_id')->nullable()->index()->comment('Nguồn dữ liệu — thêm FK khi có bảng data_sources');
            $table->boolean('is_synthetic')->comment('Dữ liệu giả lập — hệ thống tự xác định');
            $table->timestamps();
            

            // Indexes
            $table->unique(['person_id', 'period_id']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('labor_profiles');
    }
};