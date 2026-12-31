<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bản chụp Bản sao số là bất biến, kể cả khi sửa thẳng trong CSDL: không sửa nội dung, không xóa, chỉ được chuyển từ đang dùng sang đã thay thế.
 * hash_version = 1 là bản chụp có từ trước, mã băm chưa gồm điểm; giữ nguyên, không băm lại lịch sử.
 */
return new class extends Migration
{
    private const MESSAGE = 'Ban chup Ban sao so la bat bien, khong duoc sua hay xoa.';

    private const FIXED = [
        'id', 'state_node_id', 'predecessor_snapshot_id', 'version_number', 'trigger_event_id', 'framework_version_id', 'scoring_rule_version_id', 'proficiency_level_id',
        'numeric_score', 'confidence_level', 'snapshot_hash', 'hash_version', 'has_invalidated_inputs', 'created_at', 'deleted_at',
    ];

    public function up(): void
    {
        // Máy chủ từ chối tạo trigger thì cột đã thêm vẫn còn; cấp quyền xong chạy lại được.
        Schema::hasColumn('twin_snapshots', 'hash_version') || Schema::table('twin_snapshots', function (Blueprint $table) {
            $table->unsignedTinyInteger('hash_version')->default(1)->after('snapshot_hash')->comment('Cách tính mã băm: 1 = chỉ đầu vào, 2 = gồm điểm, cấp độ và mã băm bản trước');
        });
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $this->dropTriggers();

        $changed = implode(' OR ', array_map(fn ($c) => "NOT (OLD.{$c} <=> NEW.{$c})", self::FIXED));
        $this->trigger('twin_snapshots', 'UPDATE', "{$changed} OR (NEW.status <> OLD.status AND NOT (OLD.status = 'active' AND NEW.status = 'superseded'))");
        $this->trigger('twin_snapshots', 'DELETE', 'TRUE');
        foreach (['twin_snapshot_inputs', 'twin_snapshot_contexts'] as $table) {
            $this->trigger($table, 'UPDATE', 'TRUE');
            $this->trigger($table, 'DELETE', 'TRUE');
        }
        $this->trigger('twin_state_nodes', 'DELETE', 'EXISTS (SELECT 1 FROM twin_snapshots s WHERE s.state_node_id = OLD.id)');
    }

    public function down(): void
    {
        if (DB::table('twin_snapshots')->where('hash_version', '>', 1)->exists()) {
            throw new RuntimeException('Đã có bản chụp dùng mã băm kiểu mới. Lùi bước này thì không kiểm tra được các bản đó nữa.');
        }
        $this->dropTriggers();
        Schema::table('twin_snapshots', fn (Blueprint $table) => $table->dropColumn('hash_version'));
    }

    private function dropTriggers(): void
    {
        foreach (['twin_snapshots', 'twin_snapshot_inputs', 'twin_snapshot_contexts', 'twin_state_nodes'] as $table) {
            foreach (['update', 'delete'] as $event) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_immutable_{$event}");
            }
        }
    }

    private function trigger(string $table, string $event, string $condition): void
    {
        $name = "{$table}_immutable_" . strtolower($event);
        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW
            BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '" . self::MESSAGE . "'; END IF; END");
    }
};
