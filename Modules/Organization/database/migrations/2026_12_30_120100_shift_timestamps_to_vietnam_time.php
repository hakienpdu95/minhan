<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hệ thống chuyển từ giờ UTC sang giờ Việt Nam (config/app.php). Thời điểm đã lưu được cộng 7 tiếng để vẫn chỉ đúng lúc đó.
 * Giá trị đúng 00:00:00 là ngày do người dùng chọn, không phải thời điểm, nên giữ nguyên. Chạy trước khi khóa kỳ đã chốt ở CSDL.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Máy cài mới chưa có tài khoản nào: mọi thời điểm đều đã ghi theo giờ Việt Nam.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) || ! DB::table('users')->exists()) {
            return;
        }
        $columns = DB::select("SELECT c.TABLE_NAME t, c.COLUMN_NAME c FROM information_schema.COLUMNS c JOIN information_schema.TABLES b ON b.TABLE_SCHEMA = c.TABLE_SCHEMA AND b.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = ? AND b.TABLE_TYPE = 'BASE TABLE' AND c.DATA_TYPE IN ('datetime', 'timestamp') AND c.EXTRA NOT LIKE '%GENERATED%'", [DB::getDatabaseName()]);

        DB::transaction(function () use ($columns) {
            foreach (collect($columns)->groupBy('t') as $table => $group) {
                $sets = $group->map(fn ($row) => "`{$row->c}` = IF(TIME(`{$row->c}`) = '00:00:00', `{$row->c}`, `{$row->c}` + INTERVAL 7 HOUR)")->implode(', ');
                DB::statement("UPDATE `{$table}` SET {$sets}");
            }
        });
    }

    /** Không trừ lại: đổi múi giờ là việc một chiều, trừ khi config/app.php cũng quay về UTC. */
    public function down(): void {}
};
