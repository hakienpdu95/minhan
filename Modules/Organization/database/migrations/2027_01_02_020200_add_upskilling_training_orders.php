<?php

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum as R;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Đơn đào tạo nâng cao dựa trên bản tổng hợp khoảng cách, năng lực của khóa học, học viên, duyệt nội bộ. Đơn tuyển dụng cũ giữ nguyên nội dung, chỉ đổi mã trạng thái. */
return new class extends Migration
{
    /** Mã cũ => mã mới. */
    private const STATUSES = ['cho_duyet' => 'sent', 'da_nhan' => 'accepted', 'tu_choi' => 'rejected', 'da_huy' => 'cancelled', 'hoan_thanh' => 'completed'];

    /** Cột của đơn tuyển dụng; đơn nâng cao để trống. */
    private const RECRUITMENT = ['recruitment_demand_id', 'period_id', 'job_category_id', 'academic_major_id'];

    private const COLUMNS = ['order_type', 'gap_summary_id', 'training_offering_id', 'course_name', 'is_synthetic', 'approval_mode', 'approved_by', 'approved_at', 'returned_reason', 'sent_at', 'completed_at'];

    private const CHECKS = [
        'training_orders' => [
            'training_orders_status'   => "status IN ('draft', 'pending_internal_approval', 'sent', 'accepted', 'in_progress', 'rejected', 'cancelled', 'completed')",
            'training_orders_trained'  => "trained_quantity IS NULL OR trained_quantity <= quantity",
            'training_orders_approval' => "(approval_mode IS NULL OR approval_mode IN ('direct_send', 'require_approval')) AND (approved_by IS NULL OR approved_by <> sent_by)",
            // Phải duyệt nội bộ thì chưa duyệt không ra khỏi đơn vị được.
            'training_orders_released' => "sent_at IS NULL OR approval_mode IS NULL OR approval_mode <> 'require_approval' OR approved_by IS NOT NULL",
            'training_orders_sent'     => "status IN ('draft', 'pending_internal_approval', 'cancelled') OR sent_at IS NOT NULL",
            'training_orders_type'     => "(order_type = 'recruitment' AND recruitment_demand_id IS NOT NULL AND period_id IS NOT NULL AND job_category_id IS NOT NULL AND academic_major_id IS NOT NULL AND gap_summary_id IS NULL)
                OR (order_type = 'upskilling' AND recruitment_demand_id IS NULL AND period_id IS NULL AND job_category_id IS NULL AND academic_major_id IS NULL AND gap_summary_id IS NOT NULL AND training_offering_id IS NOT NULL AND needed_by IS NOT NULL AND is_synthetic = 1)",
        ],
        'training_offering_competencies' => ['training_offering_competencies_levels' => 'entry_level < exit_level AND exit_level <= 5'],
        'training_order_competencies'    => [
            'training_order_competencies_levels' => 'from_level < to_level AND to_level <= 5 AND quantity > 0',
            'training_order_competencies_course' => '(entry_level IS NULL AND exit_level IS NULL) OR (entry_level <= from_level AND exit_level >= to_level)',
        ],
        'training_order_participants'    => [
            'training_order_participants_status'         => "status IN ('enrolled', 'completed', 'not_passed', 'dropped_out')",
            // Thôi học thì giữ dòng, luôn có lý do và thời điểm.
            'training_order_participants_dropped'        => "(status = 'dropped_out') = (dropped_at IS NOT NULL) AND (status = 'dropped_out') = (dropped_reason IS NOT NULL)",
            'training_order_participants_synthetic_only' => 'is_synthetic = 1',
        ],
    ];

    /** Bảng có số người theo dòng, phụ thuộc nhau qua hai bảng nên phải dùng trigger thay cho CHECK. */
    private const QUANTITY = 'So nguoi cua mot nang luc khong duoc vuot so nguoi cua don.';

    private const CLOSED = 'Ky bao cao da chot, khong duoc them, sua hoac xoa so lieu.';

    public function up(): void
    {
        $this->orders();
        $this->children();
        foreach (self::CHECKS as $table => $checks) {
            foreach ($checks as $name => $condition) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
        $this->triggers();

        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate(['name' => P::TRAINING_ORDER_APPROVE->value, 'guard_name' => 'web']);
            Role::with('permissions')->whereIn('name', [R::OrgManager->value, R::BusinessAdmin->value])->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
            $oversee = Permission::firstOrCreate(['name' => P::TRAINING_ORDER_OVERSEE->value, 'guard_name' => 'web']);
            Role::with('permissions')->where(['name' => R::LaborDepartment->value, 'guard_name' => 'web'])->whereNull('organization_id')->get()->each->givePermissionTo($oversee);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    private function orders(): void
    {
        Schema::table('training_orders', function (Blueprint $table) {
            $table->string('status', 30)->default('sent')->comment('draft/pending_internal_approval/sent/accepted/in_progress/rejected/cancelled/completed')->change();
        });
        foreach (self::RECRUITMENT as $column) {
            DB::statement("ALTER TABLE training_orders MODIFY {$column} CHAR(36) NULL");
        }
        if (! Schema::hasColumn('training_orders', 'order_type')) {
            Schema::table('training_orders', function (Blueprint $table) {
                $table->string('order_type', 20)->default('recruitment')->index()->comment('recruitment/upskilling');
                $table->foreignUuid('gap_summary_id')->nullable()->comment('Bản tổng hợp khoảng cách làm căn cứ')->constrained('gap_summaries')->restrictOnDelete();
                $table->foreignUuid('training_offering_id')->nullable()->comment('Khóa học được chọn')->constrained('training_offerings')->restrictOnDelete();
                $table->string('course_name')->nullable()->comment('Tên khóa, chép lúc cơ sở nhận đơn');
                $table->boolean('is_synthetic')->default(false)->comment('Dữ liệu giả lập, hệ thống tự tính từ bản tổng hợp');
                $table->string('approval_mode', 20)->nullable()->comment('direct_send/require_approval, ghi lại lúc gửi');
                $table->foreignUuid('approved_by')->nullable()->comment('Người duyệt nội bộ, khác người lập')->constrained('users')->restrictOnDelete();
                $table->timestamp('approved_at')->nullable()->comment('Thời điểm duyệt nội bộ');
                $table->string('returned_reason', 500)->nullable()->comment('Lý do trả lại khi duyệt nội bộ');
                $table->timestamp('sent_at')->nullable()->comment('Thời điểm gửi sang cơ sở đào tạo; trống thì cơ sở chưa thấy đơn');
                $table->timestamp('completed_at')->nullable()->comment('Thời điểm cơ sở ghi hoàn thành');
            });
        }
        foreach (self::STATUSES as $old => $new) {
            DB::table('training_orders')->where('status', $old)->update(['status' => $new]);
        }
        DB::statement('UPDATE training_orders SET sent_at = created_at WHERE sent_at IS NULL');
        DB::statement("UPDATE training_orders SET completed_at = updated_at WHERE completed_at IS NULL AND status = 'completed'");
    }

    private function children(): void
    {
        if (! Schema::hasTable('training_offering_competencies')) {
            Schema::create('training_offering_competencies', function (Blueprint $table) {
                $this->head($table);
                $table->foreignUuid('training_offering_id')->comment('Khóa học')->constrained('training_offerings')->cascadeOnDelete();
                $table->foreignUuid('framework_version_id')->comment('Phiên bản khung')->constrained('competency_frameworks')->restrictOnDelete();
                $table->foreignUuid('competency_id')->constrained('competencies')->restrictOnDelete();
                $table->unsignedTinyInteger('entry_level')->comment('Cấp đầu vào; 0 là chưa đạt L1');
                $table->unsignedTinyInteger('exit_level')->comment('Cấp đầu ra');
                $table->boolean('is_synthetic')->default(false)->comment('Chép từ cơ sở đào tạo; không phải dữ liệu người lao động');
                $table->timestamps();
                $table->unique(['training_offering_id', 'framework_version_id', 'competency_id'], 'training_offering_competencies_unique');
            });
        }
        if (! Schema::hasTable('training_order_competencies')) {
            Schema::create('training_order_competencies', function (Blueprint $table) {
                $this->head($table);
                $table->foreignUuid('training_order_id')->constrained('training_orders')->cascadeOnDelete();
                $table->foreignUuid('framework_version_id')->constrained('competency_frameworks')->restrictOnDelete();
                $table->foreignUuid('competency_id')->constrained('competencies')->restrictOnDelete();
                $table->string('competency_label')->comment('Mã và tên lúc đặt');
                $table->unsignedTinyInteger('from_level')->comment('Từ cấp; 0 là chưa đạt L1');
                $table->unsignedTinyInteger('to_level')->comment('Tới cấp');
                $table->unsignedInteger('quantity')->comment('Số người học năng lực này');
                $table->unsignedTinyInteger('entry_level')->nullable()->comment('Đầu vào của khóa, chép lúc nhận đơn');
                $table->unsignedTinyInteger('exit_level')->nullable()->comment('Đầu ra của khóa, chép lúc nhận đơn');
                $table->timestamps();
                $table->unique(['training_order_id', 'competency_id'], 'training_order_competencies_unique');
            });
        }
        if (! Schema::hasTable('training_order_participants')) {
            Schema::create('training_order_participants', function (Blueprint $table) {
                $this->head($table);
                $table->foreignUuid('training_order_id')->constrained('training_orders')->cascadeOnDelete();
                $table->foreignUuid('person_id')->comment('Học viên; chỉ đơn vị đặt hàng xem được')->constrained('persons')->restrictOnDelete();
                $table->string('status', 20)->default('enrolled')->comment('enrolled/completed/not_passed/dropped_out');
                $table->timestamp('dropped_at')->nullable()->comment('Thời điểm ghi thôi học');
                $table->string('dropped_reason', 500)->nullable()->comment('Lý do thôi học');
                $table->boolean('is_synthetic')->default(false)->comment('Dữ liệu giả lập, hệ thống tự tính từ người và đơn vị');
                $table->foreignUuid('added_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
                $table->unique(['training_order_id', 'person_id']);
            });
        }
        if (! Schema::hasTable('training_order_participant_lines')) {
            Schema::create('training_order_participant_lines', function (Blueprint $table) {
                $this->head($table);
                $table->foreignUuid('participant_id')->constrained('training_order_participants')->cascadeOnDelete();
                $table->foreignUuid('order_competency_id')->constrained('training_order_competencies')->cascadeOnDelete();
                $table->unsignedTinyInteger('level_at_enrolment')->comment('Cấp hiện tại lúc gắn vào đơn');
                $table->timestamps();
                $table->unique(['participant_id', 'order_competency_id'], 'training_order_participant_lines_unique');
            });
        }
    }

    private function triggers(): void
    {
        $this->dropTriggers();
        foreach (['INSERT', 'UPDATE'] as $event) {
            $this->trigger('training_order_competencies', 'quantity', $event, 'NEW.quantity > (SELECT o.quantity FROM training_orders o WHERE o.id = NEW.training_order_id)', self::QUANTITY);
        }
        $this->trigger('training_orders', 'quantity', 'UPDATE', 'EXISTS (SELECT 1 FROM training_order_competencies c WHERE c.training_order_id = NEW.id AND c.quantity > NEW.quantity)', self::QUANTITY);
        foreach (['INSERT' => 'NEW.training_offering_id', 'UPDATE' => 'OLD.training_offering_id, NEW.training_offering_id', 'DELETE' => 'OLD.training_offering_id'] as $event => $ids) {
            $this->trigger('training_offering_competencies', 'closed', $event, "EXISTS (SELECT 1 FROM training_offerings t JOIN reporting_periods p ON p.id = t.period_id WHERE t.id IN ({$ids}) AND p.status = 'da_chot' AND p.code NOT LIKE 'MOCK-%' LOCK IN SHARE MODE)", self::CLOSED);
        }
    }

    private function trigger(string $table, string $kind, string $event, string $condition, string $message): void
    {
        DB::unprepared("CREATE TRIGGER {$table}_{$kind}_" . strtolower($event) . " BEFORE {$event} ON {$table} FOR EACH ROW BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END IF; END");
    }

    private function dropTriggers(): void
    {
        foreach (['training_order_competencies_quantity_insert', 'training_order_competencies_quantity_update', 'training_orders_quantity_update',
            'training_offering_competencies_closed_insert', 'training_offering_competencies_closed_update', 'training_offering_competencies_closed_delete'] as $name) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        }
    }

    private function head(Blueprint $table): void
    {
        $table->uuid('id')->primary();
        $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
    }

    public function down(): void
    {
        // Bản cũ không có chỗ chứa các đơn này; xóa âm thầm là mất dữ liệu của đơn vị.
        if (DB::table('training_orders')->where('order_type', 'upskilling')->orWhereIn('status', ['draft', 'pending_internal_approval', 'in_progress'])->exists()) {
            throw new RuntimeException('Còn đơn đào tạo nâng cao hoặc đơn đang duyệt nội bộ, đang học. Xử lý xong mới quay lại bản cũ được.');
        }
        $this->dropTriggers();
        foreach (array_keys(self::CHECKS['training_orders']) as $name) {
            DB::statement("ALTER TABLE training_orders DROP CONSTRAINT IF EXISTS {$name}");
        }
        foreach (['training_order_participant_lines', 'training_order_participants', 'training_order_competencies', 'training_offering_competencies'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('training_orders', function (Blueprint $table) {
            foreach (['gap_summary_id', 'training_offering_id', 'approved_by'] as $column) {
                $table->dropForeign([$column]);
            }
        });
        Schema::table('training_orders', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
        foreach (self::STATUSES as $old => $new) {
            DB::table('training_orders')->where('status', $new)->update(['status' => $old]);
        }
        foreach (self::RECRUITMENT as $column) {
            DB::statement("ALTER TABLE training_orders MODIFY {$column} CHAR(36) NOT NULL");
        }
        Schema::table('training_orders', function (Blueprint $table) {
            $table->string('status', 20)->default('cho_duyet')->comment('cho_duyet/da_nhan/tu_choi/da_huy/hoan_thanh')->change();
        });
        Permission::whereIn('name', ['training_order.approve', 'training_order.oversee'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
