<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sáu cột chưa từng có dữ liệu và không nơi nào đọc. Còn dữ liệu thì dừng, không xóa. */
return new class extends Migration
{
    private const COLUMNS = [
        'role_profiles'      => ['target_output', 'review_cycle_months', 'approver_id'],
        'role_profile_tasks' => ['frequency', 'complexity_level', 'risk_level'],
    ];

    public function up(): void
    {
        $present = [];
        foreach (self::COLUMNS as $table => $columns) {
            $present[$table] = array_values(array_filter($columns, fn ($column) => Schema::hasColumn($table, $column)));
            foreach ($present[$table] as $column) {
                if (DB::table($table)->whereNotNull($column)->where($column, '!=', '')->exists()) {
                    throw new RuntimeException("Cột {$table}.{$column} đang có dữ liệu. Hãy chuyển sang bản mô tả công việc trước khi bỏ cột.");
                }
            }
        }
        foreach (array_filter($present) as $table => $columns) {
            $foreign = collect(Schema::getForeignKeys($table))->first(fn ($key) => $key['columns'] === ['approver_id']);
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $foreign) {
                $foreign && $blueprint->dropForeign($foreign['name']);
                $blueprint->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        Schema::table('role_profiles', function (Blueprint $table) {
            $table->string('target_output')->nullable();
            $table->unsignedSmallInteger('review_cycle_months')->nullable()->comment('Chu kỳ rà soát hồ sơ (số tháng)');
            $table->foreignUuid('approver_id')->nullable()->comment('Người phê duyệt phiên bản này')->constrained('users')->nullOnDelete();
        });
        Schema::table('role_profile_tasks', function (Blueprint $table) {
            $table->string('frequency')->nullable();
            $table->string('complexity_level', 20)->nullable()->comment('Độ phức tạp của nhiệm vụ');
            $table->string('risk_level', 20)->nullable()->comment('Độ rủi ro của nhiệm vụ');
        });
    }
};
