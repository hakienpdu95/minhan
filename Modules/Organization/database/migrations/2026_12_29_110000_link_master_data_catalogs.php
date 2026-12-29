<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nâng cấp các bảng đã tồn tại. Schema mới cũng đã khai báo trong render_*_file.json, nên trên DB
 * dựng lại từ đầu mọi bước dưới đây đều được bỏ qua.
 */
return new class extends Migration
{
    private const VOCATIONAL = ['elementary', 'vocational_secondary', 'intermediate', 'college'];

    private const HIGHER = ['bachelor', 'master', 'doctorate'];

    public function up(): void
    {
        if (Schema::hasTable('academic_majors') && ! Schema::hasIndex('academic_majors', 'academic_majors_education_level_code_unique')) {
            Schema::table('academic_majors', function (Blueprint $table) {
                $table->enum('education_level', [...self::VOCATIONAL, ...self::HIGHER])->default('bachelor')->change();
                // Một mã GDNN 6 số dùng chung cho nhiều trình độ.
                $table->dropUnique(['code']);
                $table->unique(['education_level', 'code']);
            });
        }

        if (Schema::hasTable('user_credentials') && ! Schema::hasColumn('user_credentials', 'academic_major_id')) {
            Schema::table('user_credentials', function (Blueprint $table) {
                $table->foreignUuid('academic_major_id')->nullable()->after('major')->constrained('academic_majors')->nullOnDelete();
                $table->foreignUuid('university_id')->nullable()->after('issuer_name')->constrained('universities')->nullOnDelete();
            });
        }

        if (Schema::hasTable('industrial_zones') && Schema::hasTable('organizations')
            && ! Schema::hasColumn('organizations', 'industrial_zone_id')) {
            Schema::table('organizations', function (Blueprint $table) {
                $table->foreignUuid('industrial_zone_id')->nullable()->constrained('industrial_zones')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('organizations', 'industrial_zone_id')) {
            Schema::table('organizations', fn (Blueprint $table) => $table->dropConstrainedForeignId('industrial_zone_id'));
        }

        if (Schema::hasColumn('user_credentials', 'academic_major_id')) {
            Schema::table('user_credentials', function (Blueprint $table) {
                $table->dropConstrainedForeignId('academic_major_id');
                $table->dropConstrainedForeignId('university_id');
            });
        }

        if (Schema::hasIndex('academic_majors', 'academic_majors_education_level_code_unique')) {
            // Danh mục GDNN nạp lại được bằng import:academic-majors.
            DB::table('academic_majors')->whereIn('education_level', self::VOCATIONAL)->delete();
            Schema::table('academic_majors', function (Blueprint $table) {
                $table->dropUnique(['education_level', 'code']);
                $table->unique('code');
                $table->enum('education_level', self::HIGHER)->default('bachelor')->change();
            });
        }
    }
};
