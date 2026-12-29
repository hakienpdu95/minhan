<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mức yêu cầu, bắt buộc của từng năng lực nằm ở hồ sơ vị trí; ba cột ở khung không nơi nào đọc để tính.
 * Định nghĩa và phạm vi nằm ở competency_versions; bản chép ở competencies dễ lệch nên bỏ. focus_area của nhóm không nơi nào đọc.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('framework_competencies', 'weight')) {
            if (DB::table('framework_competencies')->whereNotNull('weight')->orWhereNotNull('required_level_id')->exists()) {
                throw new RuntimeException('Có khung đã nhập trọng số hoặc mức yêu cầu. Hãy chuyển sang hồ sơ vị trí trước khi bỏ cột.');
            }
            $foreign = collect(Schema::getForeignKeys('framework_competencies'))->first(fn ($key) => $key['columns'] === ['required_level_id']);
            Schema::table('framework_competencies', function (Blueprint $table) use ($foreign) {
                $foreign && $table->dropForeign($foreign['name']);
                $table->dropColumn(['required_level_id', 'weight', 'is_mandatory']);
            });
        }

        if (Schema::hasColumn('competencies', 'definition')) {
            Schema::table('competencies', fn (Blueprint $table) => $table->dropColumn(['definition', 'scope_and_exclusion']));
        }

        if (Schema::hasColumn('competency_domains', 'focus_area')) {
            Schema::table('competency_domains', fn (Blueprint $table) => $table->dropColumn('focus_area'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('competency_domains', 'focus_area')) {
            Schema::table('competency_domains', fn (Blueprint $table) => $table->string('focus_area')->nullable()->after('name'));
        }
        if (! Schema::hasColumn('framework_competencies', 'weight')) {
            Schema::table('framework_competencies', function (Blueprint $table) {
                $table->foreignUuid('required_level_id')->nullable()->after('competency_version_id')->constrained('proficiency_levels')->nullOnDelete();
                $table->decimal('weight', 5, 2)->nullable()->after('required_level_id');
                $table->boolean('is_mandatory')->default(true)->after('weight');
            });
        }

        if (! Schema::hasColumn('competencies', 'definition')) {
            Schema::table('competencies', function (Blueprint $table) {
                $table->text('definition')->nullable()->after('name')->comment('Định nghĩa chi tiết');
                $table->text('scope_and_exclusion')->nullable()->after('definition')->comment('Phạm vi và loại trừ');
            });
            foreach (['definition', 'scope_and_exclusion'] as $column) {
                DB::statement("UPDATE competencies c SET {$column} = (SELECT v.{$column} FROM competency_versions v WHERE v.competency_id = c.id ORDER BY v.created_at DESC, v.id DESC LIMIT 1)");
            }
            DB::table('competencies')->whereNull('definition')->update(['definition' => '']);
            Schema::table('competencies', fn (Blueprint $table) => $table->text('definition')->nullable(false)->comment('Định nghĩa chi tiết')->change());
        }
    }
};
