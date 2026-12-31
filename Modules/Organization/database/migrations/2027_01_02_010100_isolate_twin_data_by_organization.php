<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dữ liệu Bản sao số gắn với một đơn vị, và chỉ nhận người, đơn vị giả lập cho tới khi mở dữ liệu thật (docs/deploy.md).
 * Cờ gốc nằm ở persons, organizations: mặc định là thật, chỉ lệnh nạp mẫu và migration đặt được.
 */
return new class extends Migration
{
    /** Đơn vị do seeder và lệnh mẫu tạo. */
    private const SAMPLE_ORGANIZATIONS = "slug IN ('demo', 'cong-ty-nong-san-sach-agroviet') OR slug LIKE 'mau-dao-tao-%'";

    /** bảng => [cột người, cách suy ra đơn vị] */
    private const TABLES = [
        'evidences'             => ['person_id', 't.organization_id'],
        'twin_state_nodes'      => ['person_id', 't.organization_id'],
        'appraisal_assignments' => ['subject_person_id', '(SELECT c.organization_id FROM appraisal_cycles c WHERE c.id = t.cycle_id)'],
        'gap_analyses'          => ['person_id', '(SELECT r.organization_id FROM role_profiles r WHERE r.id = t.role_profile_id)'],
    ];

    public function up(): void
    {
        foreach (['persons', 'organizations'] as $name) {
            Schema::hasColumn($name, 'is_synthetic') || Schema::table($name, fn (Blueprint $table) => $table->boolean('is_synthetic')->default(false)
                ->comment('Dữ liệu giả lập; mặc định là thật. Chỉ lệnh nạp mẫu và migration được đặt'));
        }
        DB::statement('UPDATE organizations SET is_synthetic = 1 WHERE ' . self::SAMPLE_ORGANIZATIONS);
        // Số định danh trong CSDL chắc chắn là giả lập (có CHECK); .test là tên miền không ai đăng ký được.
        DB::statement("UPDATE persons p SET p.is_synthetic = 1 WHERE EXISTS (SELECT 1 FROM person_identifiers i WHERE i.person_id = p.id AND i.is_synthetic = 1)
            OR EXISTS (SELECT 1 FROM users u WHERE u.id = p.user_id AND u.email LIKE '%.test')");

        $this->evidenceOrganization();
        $this->nodeOrganization();

        foreach (self::TABLES as $name => [$person, $organization]) {
            Schema::hasColumn($name, 'is_synthetic') || Schema::table($name, fn (Blueprint $table) => $table->boolean('is_synthetic')->default(false)
                ->comment('Dữ liệu giả lập, hệ thống tự tính từ người và đơn vị'));
            DB::statement("UPDATE {$name} t JOIN persons p ON p.id = t.{$person} JOIN organizations o ON o.id = {$organization} SET t.is_synthetic = 1 WHERE p.is_synthetic = 1 AND o.is_synthetic = 1");
            $this->stopIfAny(DB::table($name)->where('is_synthetic', false)->pluck('id')->all(), "Bảng {$name} có dòng của người hoặc đơn vị chưa đánh dấu giả lập");
            DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_synthetic_only");
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_synthetic_only CHECK (is_synthetic = 1)");
        }
    }

    public function down(): void
    {
        $this->stopIfAny(DB::table('twin_state_nodes')->groupBy('person_id', 'competency_id')->havingRaw('COUNT(*) > 1')->pluck('person_id')->all(),
            'Có người đã có kết quả cùng một năng lực ở hai đơn vị nên không gộp lại được, theo mã người');
        foreach (array_keys(self::TABLES) as $name) {
            DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_synthetic_only");
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('is_synthetic'));
        }
        Schema::table('twin_state_nodes', function (Blueprint $table) {
            $table->dropForeign(['organization_id']);
            $table->unique(['person_id', 'competency_id']);
            $table->dropUnique('twin_state_nodes_person_competency_organization_unique');
            $table->dropColumn('organization_id');
        });
        Schema::table('evidences', fn (Blueprint $table) => $table->dropConstrainedForeignId('organization_id'));
        foreach (['persons', 'organizations'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('is_synthetic'));
        }
    }

    /** Dòng cũ: theo đơn vị của đợt đánh giá, rồi theo tổ chức duy nhất đang thuộc. Không đoán. */
    private function evidenceOrganization(): void
    {
        Schema::hasColumn('evidences', 'organization_id') || Schema::table('evidences', fn (Blueprint $table) => $table->foreignUuid('organization_id')->nullable()->after('person_id')
            ->comment('Đơn vị được nộp cho; đơn vị khác không thấy')->constrained('organizations')->restrictOnDelete());
        foreach ([
            'SELECT a.subject_person_id AS person_id, c.organization_id FROM appraisal_assignments a JOIN appraisal_cycles c ON c.id = a.cycle_id',
            "SELECT m.person_id, m.organization_id FROM memberships m WHERE m.status = 'active' AND m.deleted_at IS NULL AND (m.effective_to IS NULL OR m.effective_to >= NOW())",
        ] as $source) {
            DB::statement("UPDATE evidences e JOIN (SELECT s.person_id, MIN(s.organization_id) AS organization_id FROM ({$source}) s GROUP BY s.person_id HAVING COUNT(DISTINCT s.organization_id) = 1) one
                ON one.person_id = e.person_id SET e.organization_id = one.organization_id WHERE e.organization_id IS NULL");
        }
        $this->stopIfAny(DB::table('evidences')->whereNull('organization_id')->pluck('id')->all(), 'Không xác định được đơn vị của minh chứng');
        DB::statement("ALTER TABLE evidences MODIFY organization_id char(36) NOT NULL COMMENT 'Đơn vị được nộp cho; đơn vị khác không thấy'");
    }

    /** Kết quả thuộc đơn vị của đợt đánh giá, lấy từ phiếu làm đầu vào của bản chụp. */
    private function nodeOrganization(): void
    {
        Schema::hasColumn('twin_state_nodes', 'organization_id') || Schema::table('twin_state_nodes', fn (Blueprint $table) => $table->foreignUuid('organization_id')->nullable()->after('competency_id')
            ->comment('Đơn vị của đợt đánh giá')->constrained('organizations')->restrictOnDelete());
        DB::statement('UPDATE twin_state_nodes n JOIN (SELECT s.state_node_id, MIN(c.organization_id) AS organization_id FROM twin_snapshots s
                JOIN twin_snapshot_inputs i ON i.snapshot_id = s.id JOIN appraisal_criterion_results r ON r.id = i.reference_id JOIN appraisal_forms f ON f.id = r.form_id
                JOIN appraisal_assignments a ON a.id = f.assignment_id JOIN appraisal_cycles c ON c.id = a.cycle_id GROUP BY s.state_node_id HAVING COUNT(DISTINCT c.organization_id) = 1) one
            ON one.state_node_id = n.id SET n.organization_id = one.organization_id WHERE n.organization_id IS NULL');
        $this->stopIfAny(DB::table('twin_state_nodes')->whereNull('organization_id')->pluck('id')->all(), 'Không xác định được đơn vị của kết quả Bản sao số');
        DB::statement("ALTER TABLE twin_state_nodes MODIFY organization_id char(36) NOT NULL COMMENT 'Đơn vị của đợt đánh giá'");

        $indexes = array_column(Schema::getIndexes('twin_state_nodes'), 'name');
        Schema::table('twin_state_nodes', function (Blueprint $table) use ($indexes) {
            $new = 'twin_state_nodes_person_competency_organization_unique';
            in_array($new, $indexes, true) || $table->unique(['person_id', 'competency_id', 'organization_id'], $new);
            in_array('twin_state_nodes_person_id_competency_id_unique', $indexes, true) && $table->dropUnique(['person_id', 'competency_id']);
        });
    }

    private function stopIfAny(array $ids, string $problem): void
    {
        if ($ids !== []) {
            throw new RuntimeException("{$problem}: " . implode(', ', array_slice($ids, 0, 50)) . '. Xử lý xong rồi chạy lại.');
        }
    }
};
