<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Khóa kỳ đã chốt ở CSDL: lệnh SQL ghi thẳng cũng không thêm, sửa, xóa được số liệu của kỳ đó, không mở lại được kỳ.
 * Đơn đặt hàng đào tạo không khóa vì vẫn tiếp tục sau khi chốt. Kỳ giả lập MOCK-* được miễn để gỡ được dữ liệu mẫu.
 *
 * MySQL có bật binlog: tài khoản không phải quản trị cần log_bin_trust_function_creators = 1 mới tạo được trigger.
 */
return new class extends Migration
{
    private const LOCKED = "p.status = 'da_chot' AND p.code NOT LIKE 'MOCK-%'";

    private const MESSAGE = 'Ky bao cao da chot, khong duoc them, sua hoac xoa so lieu.';

    /** bảng => câu nối tới kỳ, {id} là giá trị cột khóa của dòng đang ghi */
    private function tables(): array
    {
        $direct = ['reporting_periods p', 'p.id', 'period_id'];

        return [
            ...array_fill_keys(['labor_profiles', 'recruitment_demands', 'training_offerings', 'training_equipment', 'indicator_values', 'reporting_period_snapshots'], $direct),
            'recruitment_demand_competencies'  => ['recruitment_demands d JOIN reporting_periods p ON p.id = d.period_id', 'd.id', 'demand_id'],
            'reporting_period_snapshot_values' => ['reporting_period_snapshots s JOIN reporting_periods p ON p.id = s.period_id', 's.id', 'snapshot_id'],
        ];
    }

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $this->down();

        foreach ($this->tables() as $table => [$from, $key, $column]) {
            foreach (['INSERT' => "NEW.{$column}", 'UPDATE' => "OLD.{$column}, NEW.{$column}", 'DELETE' => "OLD.{$column}"] as $event => $ids) {
                // Đọc có khóa: đang chốt kỳ thì lệnh ghi phải chờ, rồi bị chặn nếu kỳ đã chốt xong.
                $this->trigger($table, $event, "EXISTS (SELECT 1 FROM {$from} WHERE {$key} IN ({$ids}) AND " . self::LOCKED . ' LOCK IN SHARE MODE)');
            }
        }
        foreach (['UPDATE', 'DELETE'] as $event) {
            $this->trigger('reporting_periods', $event, str_replace('p.', 'OLD.', self::LOCKED));
        }
    }

    public function down(): void
    {
        foreach ([...array_keys($this->tables()), 'reporting_periods'] as $table) {
            foreach (['INSERT', 'UPDATE', 'DELETE'] as $event) {
                DB::unprepared('DROP TRIGGER IF EXISTS ' . $this->name($table, $event));
            }
        }
    }

    private function trigger(string $table, string $event, string $condition): void
    {
        DB::unprepared("CREATE TRIGGER {$this->name($table, $event)} BEFORE {$event} ON {$table} FOR EACH ROW
            BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '" . self::MESSAGE . "'; END IF; END");
    }

    private function name(string $table, string $event): string
    {
        return "{$table}_closed_" . strtolower($event);
    }
};
