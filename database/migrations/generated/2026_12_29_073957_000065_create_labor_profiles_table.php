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
            $table->foreignUuid('job_category_id')->nullable()->constrained('job_categories')->restrictOnDelete()->comment('Nghề đang làm, hoặc nghề đang tìm nếu thất nghiệp (cấp 4-5)');
            $table->char('ward_code', 5)->nullable()->comment('Xã/phường nơi ở hiện tại');
            $table->foreign('ward_code')->references('ward_code')->on('wards')->restrictOnDelete();
            $table->string('qualification_level', 30)->nullable()->index()->comment('Trình độ chuyên môn kỹ thuật cao nhất');
            $table->foreignUuid('academic_major_id')->nullable()->constrained('academic_majors')->restrictOnDelete()->comment('Ngành của bằng cấp cao nhất');
            $table->string('digital_skill_level', 20)->nullable()->comment('none/basic/advanced, tự khai');
            $table->string('social_insurance', 20)->nullable()->comment('none/compulsory/voluntary');
            $table->boolean('wants_training')->nullable()->comment('Có nhu cầu học nghề (null = chưa hỏi)');
            $table->foreignUuid('training_major_id')->nullable()->constrained('academic_majors')->restrictOnDelete()->comment('Nghề muốn học');
            $table->boolean('is_grassroots_official')->nullable()->comment('Cán bộ cơ sở (null = chưa hỏi)');
            $table->foreignUuid('source_id')->nullable()->constrained('data_sources')->restrictOnDelete()->comment('Nguồn dữ liệu');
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