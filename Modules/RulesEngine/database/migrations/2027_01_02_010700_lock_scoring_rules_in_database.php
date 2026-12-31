<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phiên bản quy tắc chấm điểm rời trạng thái nháp là khóa: bản chụp Bản sao số ghi lại đã tính theo phiên bản nào, sửa đè thì không giải thích lại được điểm cũ.
 * Chỉ còn được chuyển tiếp trạng thái và ghi ngày hết hiệu lực. Đổi trọng số: tạo phiên bản mới ở trạng thái nháp, nạp trọng số, rồi mới kích hoạt.
 */
return new class extends Migration
{
    private const MESSAGE = 'Quy tac cham diem khong con la ban nhap, hay tao phien ban moi de doi.';

    private const FIXED = ['id', 'rule_family_id', 'version_number', 'rule_template_code', 'effective_from', 'created_at', 'deleted_at'];

    private const TABLES = ['scoring_rule_versions', 'rule_version_definitions'];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $this->down();

        $changed = implode(' OR ', array_map(fn ($c) => "NOT (OLD.{$c} <=> NEW.{$c})", self::FIXED));
        $forward = "(OLD.status = 'review' AND NEW.status IN ('active', 'retired')) OR (OLD.status = 'active' AND NEW.status = 'retired')";
        $this->trigger('scoring_rule_versions', 'UPDATE', "OLD.status <> 'draft' AND ({$changed} OR (NEW.status <> OLD.status AND NOT ({$forward}))
            OR (OLD.status = 'retired' AND NOT (OLD.effective_to <=> NEW.effective_to)))");
        $this->trigger('scoring_rule_versions', 'DELETE', "OLD.status <> 'draft'");

        foreach (['INSERT' => 'NEW.rule_version_id', 'UPDATE' => 'OLD.rule_version_id, NEW.rule_version_id', 'DELETE' => 'OLD.rule_version_id'] as $event => $ids) {
            // Đọc có khóa: đang kích hoạt thì lệnh thêm trọng số phải chờ, rồi bị chặn.
            $this->trigger('rule_version_definitions', $event, "EXISTS (SELECT 1 FROM scoring_rule_versions v WHERE v.id IN ({$ids}) AND v.status <> 'draft' LOCK IN SHARE MODE)");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            foreach (['insert', 'update', 'delete'] as $event) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_locked_{$event}");
            }
        }
    }

    private function trigger(string $table, string $event, string $condition): void
    {
        DB::unprepared("CREATE TRIGGER {$table}_locked_" . strtolower($event) . " BEFORE {$event} ON {$table} FOR EACH ROW
            BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '" . self::MESSAGE . "'; END IF; END");
    }
};
