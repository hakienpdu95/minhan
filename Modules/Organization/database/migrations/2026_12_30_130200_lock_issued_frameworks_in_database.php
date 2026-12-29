<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Khung không còn là nháp thì khóa nội dung ở CSDL: khung, danh sách Bộ chuẩn, và mọi phiên bản Bộ chuẩn, cấp độ, kỹ năng, tiêu chí nó đang dùng.
 * Muốn sửa phải tạo phiên bản mới. Khung mẫu MAU-* được miễn để gỡ được. Mã bất biến không bao giờ đổi được.
 */
return new class extends Migration
{
    private const LOCKED = "f.status <> 'draft' AND f.code NOT LIKE 'MAU-%'";

    private const MESSAGE = 'Khung nang luc khong con la ban nhap, hay tao phien ban moi de sua.';

    private const VERSION_LINK = 'framework_competencies l JOIN competency_frameworks f ON f.id = l.framework_version_id WHERE l.competency_version_id';

    private const TABLES = ['competency_frameworks', 'framework_competencies', 'competency_versions', 'proficiency_levels', 'skill_versions', 'criteria', 'competencies', 'skills'];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $this->down();

        $children = [
            'framework_competencies' => ['competency_frameworks f WHERE f.id', 'framework_version_id'],
            'proficiency_levels'     => [self::VERSION_LINK, 'competency_version_id'],
            'skill_versions'         => [self::VERSION_LINK, 'competency_version_id'],
            'criteria'               => ['proficiency_levels p JOIN framework_competencies l ON l.competency_version_id = p.competency_version_id JOIN competency_frameworks f ON f.id = l.framework_version_id WHERE p.id', 'proficiency_level_id'],
        ];
        foreach ($children as $table => [$from, $column]) {
            foreach (['INSERT' => "NEW.{$column}", 'UPDATE' => "OLD.{$column}, NEW.{$column}", 'DELETE' => "OLD.{$column}"] as $event => $ids) {
                $this->trigger($table, $event, $this->used($from, $ids));
            }
        }

        $this->trigger('competency_versions', 'UPDATE', $this->changed(['competency_id', 'version_number', 'name', 'definition', 'scope_and_exclusion', 'lead_agencies', 'target_audience', 'assessment_basis', 'deleted_at'])
            . ' AND ' . $this->used(self::VERSION_LINK, 'OLD.id'));
        $this->trigger('competency_versions', 'DELETE', $this->used(self::VERSION_LINK, 'OLD.id'));

        $locked = str_replace('f.', 'OLD.', self::LOCKED);
        // Chờ duyệt được trả về nháp; đã hiệu lực thì không.
        $this->trigger('competency_frameworks', 'UPDATE', "{$locked} AND (" . $this->changed(['code', 'name', 'version', 'description', 'legal_basis', 'effective_from', 'scoring_rule_version_id', 'deleted_at'])
            . " OR (OLD.status <> 'in_review' AND NEW.status IN ('draft', 'in_review')))");
        $this->trigger('competency_frameworks', 'DELETE', $locked);

        foreach (['competencies', 'skills'] as $table) {
            $this->trigger($table, 'UPDATE', $this->changed(['open_code']), 'Ma bat bien khong duoc doi.');
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            foreach (['INSERT', 'UPDATE', 'DELETE'] as $event) {
                DB::unprepared('DROP TRIGGER IF EXISTS ' . $this->name($table, $event));
            }
        }
    }

    private function changed(array $columns): string
    {
        return '(' . implode(' OR ', array_map(fn ($c) => "NOT (OLD.{$c} <=> NEW.{$c})", $columns)) . ')';
    }

    /** Đọc có khóa: đang duyệt khung thì lệnh ghi phải chờ, rồi bị chặn nếu khung đã duyệt xong. */
    private function used(string $from, string $ids): string
    {
        return "EXISTS (SELECT 1 FROM {$from} IN ({$ids}) AND " . self::LOCKED . ' LOCK IN SHARE MODE)';
    }

    private function trigger(string $table, string $event, string $condition, string $message = self::MESSAGE): void
    {
        DB::unprepared("CREATE TRIGGER {$this->name($table, $event)} BEFORE {$event} ON {$table} FOR EACH ROW
            BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END IF; END");
    }

    private function name(string $table, string $event): string
    {
        return "{$table}_issued_" . strtolower($event);
    }
};
