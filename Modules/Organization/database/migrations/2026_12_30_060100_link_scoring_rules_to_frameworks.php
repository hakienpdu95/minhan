<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mỗi khung năng lực gắn với đúng một phiên bản quy tắc chấm điểm; trọng số lưu cùng biến số của quy tắc;
 * bộ chuẩn năng lực có thêm nội dung của Phụ biểu 6; thang M0-M5 đổi thành L1-L5.
 */
return new class extends Migration
{
    private const STANDARD_COLUMNS = ['lead_agencies' => 'Chủ thể kiến tạo', 'target_audience' => 'Đối tượng áp dụng', 'assessment_basis' => 'Chuẩn đánh giá'];

    public function up(): void
    {
        if (Schema::hasTable('competency_frameworks') && ! Schema::hasColumn('competency_frameworks', 'scoring_rule_version_id')) {
            Schema::table('competency_frameworks', function (Blueprint $table) {
                $table->foreignUuid('scoring_rule_version_id')->nullable()->after('status')->comment('Quy tắc chấm điểm của khung')
                    ->constrained('scoring_rule_versions')->restrictOnDelete();
            });
            // Khung đang chạy vốn dùng quy tắc hiệu lực duy nhất. Có nhiều quy tắc thì không đoán, để người quản trị chọn.
            $active = DB::table('scoring_rule_versions')->where('status', 'active')->whereNull('deleted_at')->pluck('id');
            if ($active->count() === 1) {
                DB::table('competency_frameworks')->where('status', 'active')->update(['scoring_rule_version_id' => $active->first()]);
            }
        }

        if (Schema::hasTable('rule_version_definitions') && ! Schema::hasColumn('rule_version_definitions', 'value')) {
            Schema::table('rule_version_definitions', fn (Blueprint $table) => $table->decimal('value', 8, 4)->nullable()->after('is_required')->comment('Giá trị của biến số'));
        }

        if (Schema::hasTable('competency_versions') && ! Schema::hasColumn('competency_versions', 'lead_agencies')) {
            Schema::table('competency_versions', function (Blueprint $table) {
                foreach (self::STANDARD_COLUMNS as $column => $comment) {
                    $table->text($column)->nullable()->comment($comment);
                }
            });
        }

        if (Schema::hasTable('proficiency_levels')) {
            foreach (range(1, 5) as $value) {
                DB::table('proficiency_levels')->where('level_value', $value)->where('level_code', "M{$value}")->update(['level_code' => "L{$value}"]);
            }
            // M0 nghĩa là "chưa đủ dữ liệu", không phải một cấp độ. Chỉ ẩn dòng chưa nơi nào dùng.
            DB::table('proficiency_levels')->where('level_value', 0)->where('level_code', 'M0')->whereNull('deleted_at')
                ->whereNotIn('id', DB::table('criteria')->select('proficiency_level_id'))
                ->whereNotIn('id', DB::table('twin_snapshots')->whereNotNull('proficiency_level_id')->select('proficiency_level_id'))
                ->when(Schema::hasColumn('framework_competencies', 'required_level_id'), fn ($q) => $q
                    ->whereNotIn('id', DB::table('framework_competencies')->whereNotNull('required_level_id')->select('required_level_id')))
                ->update(['deleted_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('competency_frameworks', 'scoring_rule_version_id')) {
            Schema::table('competency_frameworks', fn (Blueprint $table) => $table->dropConstrainedForeignId('scoring_rule_version_id'));
        }
        if (Schema::hasColumn('rule_version_definitions', 'value')) {
            Schema::table('rule_version_definitions', fn (Blueprint $table) => $table->dropColumn('value'));
        }
        if (Schema::hasColumn('competency_versions', 'lead_agencies')) {
            Schema::table('competency_versions', fn (Blueprint $table) => $table->dropColumn(array_keys(self::STANDARD_COLUMNS)));
        }
        foreach (range(1, 5) as $value) {
            DB::table('proficiency_levels')->where('level_value', $value)->where('level_code', "L{$value}")->update(['level_code' => "M{$value}"]);
        }
        DB::table('proficiency_levels')->where('level_value', 0)->where('level_code', 'M0')->update(['deleted_at' => null]);
    }
};
