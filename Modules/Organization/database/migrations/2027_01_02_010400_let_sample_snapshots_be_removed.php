<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Bản chụp chấm theo khung mẫu MAU-* được xóa để gỡ dữ liệu mẫu, như khung mẫu đã được miễn khóa. Vẫn không ai sửa được. */
return new class extends Migration
{
    private const MESSAGE = 'Ban chup Ban sao so la bat bien, khong duoc sua hay xoa.';

    private const LOCKED = "f.code NOT LIKE 'MAU-%'";

    public function up(): void
    {
        $snapshot = 'EXISTS (SELECT 1 FROM twin_snapshots s JOIN competency_frameworks f ON f.id = s.framework_version_id WHERE s.id = OLD.snapshot_id AND ' . self::LOCKED . ')';
        $this->replace([
            'twin_snapshots'          => 'EXISTS (SELECT 1 FROM competency_frameworks f WHERE f.id = OLD.framework_version_id AND ' . self::LOCKED . ')',
            'twin_snapshot_inputs'    => $snapshot,
            'twin_snapshot_contexts'  => $snapshot,
        ]);
    }

    public function down(): void
    {
        $this->replace(array_fill_keys(['twin_snapshots', 'twin_snapshot_inputs', 'twin_snapshot_contexts'], 'TRUE'));
    }

    private function replace(array $conditions): void
    {
        foreach ($conditions as $table => $condition) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_immutable_delete");
            DB::unprepared("CREATE TRIGGER {$table}_immutable_delete BEFORE DELETE ON {$table} FOR EACH ROW
                BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '" . self::MESSAGE . "'; END IF; END");
        }
    }
};
