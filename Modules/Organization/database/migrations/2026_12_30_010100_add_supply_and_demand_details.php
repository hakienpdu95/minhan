<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECK = 'recruitment_demands_salary_range';

    public function up(): void
    {
        if (Schema::hasTable('labor_profiles') && ! Schema::hasColumn('labor_profiles', 'qualification_level')) {
            Schema::table('labor_profiles', function (Blueprint $table) {
                $table->string('qualification_level', 30)->nullable()->after('ward_code')->index()->comment('Trình độ chuyên môn kỹ thuật cao nhất');
                $table->foreignUuid('academic_major_id')->nullable()->after('qualification_level')->comment('Ngành của bằng cấp cao nhất')
                    ->constrained('academic_majors')->restrictOnDelete();
                $table->string('digital_skill_level', 20)->nullable()->after('academic_major_id')->comment('none/basic/advanced, tự khai');
                $table->string('social_insurance', 20)->nullable()->after('digital_skill_level')->comment('none/compulsory/voluntary');
                $table->boolean('wants_training')->nullable()->after('social_insurance')->comment('Có nhu cầu học nghề (null = chưa hỏi)');
                $table->foreignUuid('training_major_id')->nullable()->after('wants_training')->comment('Nghề muốn học')
                    ->constrained('academic_majors')->restrictOnDelete();
            });
        }

        if (Schema::hasTable('recruitment_demands') && ! Schema::hasColumn('recruitment_demands', 'salary_min')) {
            Schema::table('recruitment_demands', function (Blueprint $table) {
                $table->unsignedInteger('salary_min')->nullable()->after('quantity')->comment('Lương dự kiến từ (đồng/tháng)');
                $table->unsignedInteger('salary_max')->nullable()->after('salary_min')->comment('Lương dự kiến đến (đồng/tháng)');
                $table->string('min_qualification_level', 30)->nullable()->after('salary_max')->comment('Trình độ tối thiểu');
                $table->string('required_skills', 500)->nullable()->after('min_qualification_level')->comment('Yêu cầu kỹ năng, dạng chữ vì chưa có khung kỹ năng');
                $table->date('needed_by')->nullable()->after('required_skills')->index()->comment('Thời điểm cần người');
            });
        }

        // Tách khỏi việc thêm cột: khi cài mới bằng migration:generate --fresh, cột đã có sẵn từ JSON nhưng CHECK thì chưa.
        // SQLite không thêm được CHECK vào bảng có sẵn; ở đó chỉ còn lớp chặn trong model.
        if (Schema::hasTable('recruitment_demands') && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE recruitment_demands DROP CONSTRAINT IF EXISTS ' . self::CHECK);
            DB::statement('ALTER TABLE recruitment_demands ADD CONSTRAINT ' . self::CHECK
                . ' CHECK (salary_min IS NULL OR salary_max IS NULL OR salary_min <= salary_max)');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('recruitment_demands') && Schema::hasColumn('recruitment_demands', 'salary_min')) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE recruitment_demands DROP CONSTRAINT IF EXISTS ' . self::CHECK);
            }
            Schema::table('recruitment_demands', function (Blueprint $table) {
                $table->dropIndex(['needed_by']);
                $table->dropColumn(['salary_min', 'salary_max', 'min_qualification_level', 'required_skills', 'needed_by']);
            });
        }

        if (Schema::hasTable('labor_profiles') && Schema::hasColumn('labor_profiles', 'qualification_level')) {
            Schema::table('labor_profiles', function (Blueprint $table) {
                $table->dropForeign(['academic_major_id']);
                $table->dropForeign(['training_major_id']);
                $table->dropIndex(['qualification_level']);
                $table->dropColumn(['qualification_level', 'academic_major_id', 'digital_skill_level', 'social_insurance', 'wants_training', 'training_major_id']);
            });
        }
    }
};
