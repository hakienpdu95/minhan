<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bản tổng hợp khoảng cách của một vị trí trong một đơn vị. Lưu số thật để tính trần đặt đơn; việc ẩn ô ít người làm ở tầng trả dữ liệu.
 * Năm cột là phân hoạch, bảng cấp 0…n phải cộng lại đúng ba cột đầu. Chốt xong thì CSDL khóa; muốn đổi thì lập bản thay thế.
 */
return new class extends Migration
{
    private const TABLES = ['gap_summary_item_levels', 'gap_summary_items', 'gap_summaries'];

    private const CHECKS = [
        'gap_summaries' => [
            'gap_summaries_status'         => "status IN ('draft', 'finalized')",
            'gap_summaries_finalized'      => "(status = 'finalized') = (finalized_by IS NOT NULL AND finalized_at IS NOT NULL)",
            'gap_summaries_synthetic_only' => 'is_synthetic = 1',
        ],
        'gap_summary_items' => [
            'gap_summary_items_partition' => 'meets_target + at_min_below_target + below_min + insufficient_data + needs_reverification = people_count',
            'gap_summary_items_levels'    => 'min_level >= 1 AND min_level <= target_level',
        ],
    ];

    private const LOCKED = 'Ban tong hop da chot, hay lap ban thay the.';

    private const MISMATCH = 'So trong ban tong hop khong khop nhau, chua chot duoc.';

    public function up(): void
    {
        if (! Schema::hasTable('gap_summaries')) {
            Schema::create('gap_summaries', function (Blueprint $table) {
                $this->head($table);
                $table->foreignUuid('organization_id')->comment('Đơn vị')->constrained('organizations')->restrictOnDelete();
                $table->foreignUuid('job_position_id')->comment('Vị trí')->constrained('job_positions')->restrictOnDelete();
                $table->foreignUuid('role_profile_id')->comment('Phiên bản hồ sơ vị trí dùng để so')->constrained('role_profiles')->restrictOnDelete();
                $table->foreignUuid('framework_version_id')->comment('Phiên bản khung năng lực')->constrained('competency_frameworks')->restrictOnDelete();
                $table->unsignedInteger('version_no')->comment('Tăng riêng theo đơn vị và vị trí');
                $table->string('status', 20)->default('draft')->comment('draft/finalized');
                $table->unsignedInteger('people_count')->comment('Số người đang giữ vị trí và đồng ý cho dùng Bản sao số');
                $table->boolean('is_synthetic')->default(false)->comment('Dữ liệu giả lập, hệ thống tự tính từ đơn vị và người');
                $table->foreignUuid('created_by')->comment('Người lập')->constrained('users')->restrictOnDelete();
                $table->foreignUuid('finalized_by')->nullable()->comment('Người chốt')->constrained('users')->restrictOnDelete();
                $table->timestamp('finalized_at')->nullable()->comment('Mốc chốt, dùng để tính đơn hoàn thành sau đó');
                $table->timestamps();
                $table->unique(['organization_id', 'job_position_id', 'version_no'], 'gap_summaries_version_unique');
            });
        }
        if (! Schema::hasTable('gap_summary_items')) {
            Schema::create('gap_summary_items', function (Blueprint $table) {
                $this->head($table);
                $table->foreignUuid('gap_summary_id')->constrained('gap_summaries')->cascadeOnDelete();
                $table->foreignUuid('competency_id')->constrained('competencies')->restrictOnDelete();
                $table->string('competency_label')->comment('Mã và tên lúc lập');
                $table->unsignedTinyInteger('min_level')->comment('Chép từ hồ sơ vị trí');
                $table->unsignedTinyInteger('target_level')->comment('Chép từ hồ sơ vị trí');
                $table->unsignedInteger('people_count')->comment('Bằng people_count của bản tổng hợp');
                $table->unsignedInteger('meets_target')->comment('Đạt mục tiêu');
                $table->unsignedInteger('at_min_below_target')->comment('Đạt tối thiểu, dưới mục tiêu');
                $table->unsignedInteger('below_min')->comment('Dưới tối thiểu, gồm chưa đạt L1');
                $table->unsignedInteger('insufficient_data')->comment('Chưa đủ dữ liệu');
                $table->unsignedInteger('needs_reverification')->comment('Cần xác minh lại');
                $table->timestamps();
                $table->unique(['gap_summary_id', 'competency_id']);
            });
        }
        if (! Schema::hasTable('gap_summary_item_levels')) {
            Schema::create('gap_summary_item_levels', function (Blueprint $table) {
                $this->head($table);
                $table->foreignUuid('gap_summary_item_id')->constrained('gap_summary_items')->cascadeOnDelete();
                $table->unsignedTinyInteger('level_value')->comment('0 là chưa đạt L1');
                $table->unsignedInteger('people_count')->comment('Số người đang ở cấp này');
                $table->timestamps();
                $table->unique(['gap_summary_item_id', 'level_value']);
            });
        }
        foreach (self::CHECKS as $table => $checks) {
            foreach ($checks as $name => $condition) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
        $this->triggers();
    }

    /** Bản mẫu (khung mã MAU-) được xóa để gỡ dữ liệu mẫu, như bản chụp Bản sao số. */
    private function triggers(): void
    {
        $item  = fn (string $row) => "gap_summaries s WHERE s.id = {$row}.gap_summary_id AND s.status = 'finalized'";
        $level = fn (string $row) => "gap_summary_items i JOIN gap_summaries s ON s.id = i.gap_summary_id WHERE i.id = {$row}.gap_summary_item_id AND s.status = 'finalized'";
        $real  = " AND EXISTS (SELECT 1 FROM competency_frameworks f WHERE f.id = s.framework_version_id AND f.code NOT LIKE 'MAU-%')";
        foreach (['gap_summary_items' => $item, 'gap_summary_item_levels' => $level] as $table => $parent) {
            $this->trigger($table, 'INSERT', 'EXISTS (SELECT 1 FROM ' . $parent('NEW') . ')');
            $this->trigger($table, 'UPDATE', 'EXISTS (SELECT 1 FROM ' . $parent('OLD') . ') OR EXISTS (SELECT 1 FROM ' . $parent('NEW') . ')');
            $this->trigger($table, 'DELETE', 'EXISTS (SELECT 1 FROM ' . $parent('OLD') . $real . ')');
        }
        $this->trigger('gap_summaries', 'DELETE', "OLD.status = 'finalized' AND EXISTS (SELECT 1 FROM competency_frameworks f WHERE f.id = OLD.framework_version_id AND f.code NOT LIKE 'MAU-%')");

        $sum      = fn (string $range) => "COALESCE((SELECT SUM(l.people_count) FROM gap_summary_item_levels l WHERE l.gap_summary_item_id = i.id AND {$range}), 0)";
        $mismatch = "NOT EXISTS (SELECT 1 FROM gap_summary_items i WHERE i.gap_summary_id = NEW.id) OR EXISTS (SELECT 1 FROM gap_summary_items i WHERE i.gap_summary_id = NEW.id AND (i.people_count <> NEW.people_count
            OR i.meets_target <> {$sum('l.level_value >= i.target_level')} OR i.below_min <> {$sum('l.level_value < i.min_level')}
            OR i.at_min_below_target <> {$sum('l.level_value >= i.min_level AND l.level_value < i.target_level')}))";
        DB::unprepared('DROP TRIGGER IF EXISTS gap_summaries_locked_update');
        DB::unprepared("CREATE TRIGGER gap_summaries_locked_update BEFORE UPDATE ON gap_summaries FOR EACH ROW BEGIN
            IF OLD.status = 'finalized' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '" . self::LOCKED . "'; END IF;
            IF NEW.status = 'finalized' AND ({$mismatch}) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '" . self::MISMATCH . "'; END IF; END");
        DB::unprepared('DROP TRIGGER IF EXISTS gap_summaries_locked_insert');
        DB::unprepared("CREATE TRIGGER gap_summaries_locked_insert BEFORE INSERT ON gap_summaries FOR EACH ROW
            BEGIN IF NEW.status <> 'draft' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '" . self::MISMATCH . "'; END IF; END");
    }

    private function trigger(string $table, string $event, string $condition): void
    {
        $name = "{$table}_locked_" . strtolower($event);
        DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '" . self::LOCKED . "'; END IF; END");
    }

    private function head(Blueprint $table): void
    {
        $table->uuid('id')->primary();
        $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
