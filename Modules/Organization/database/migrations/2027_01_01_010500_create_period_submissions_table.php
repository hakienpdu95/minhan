<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Hạn nộp của kỳ và việc nộp của từng đơn vị. Có period_id nên khóa theo kỳ đã chốt như các bảng số liệu khác. */
return new class extends Migration
{
    private const CHECKS = [
        'period_submissions_status'     => "status IN ('submitted', 'returned', 'accepted')",
        'period_submissions_reason'     => "status <> 'returned' OR (returned_by IS NOT NULL AND return_reason IS NOT NULL)",
        'period_submissions_acceptance' => "status <> 'accepted' OR (accepted_by IS NOT NULL AND accepted_by <> submitted_by)",
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('reporting_periods', 'due_on')) {
            Schema::table('reporting_periods', fn (Blueprint $table) => $table->date('due_on')->nullable()->after('ends_on')->comment('Hạn nộp số liệu của các đơn vị; quá hạn chỉ đánh dấu trễ'));
        }
        if (! Schema::hasTable('period_submissions')) {
            Schema::create('period_submissions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('period_id')->constrained('reporting_periods')->restrictOnDelete();
                $table->foreignUuid('organization_id')->nullable()->comment('Tổ chức của người nộp')->constrained('organizations')->restrictOnDelete();
                $table->char('ward_code', 5)->nullable()->comment('Xã, khi đơn vị nộp là xã');
                $table->foreign('ward_code')->references('ward_code')->on('wards')->restrictOnDelete();
                $table->string('stream', 20)->comment('labor/demands/training');
                $table->string('scope_key', 36)->comment('Mã xã hoặc id tổ chức, để chặn trùng');
                $table->string('status', 20)->index()->comment('submitted/returned/accepted');
                $table->foreignUuid('submitted_by')->constrained('users')->restrictOnDelete();
                $table->timestamp('submitted_at')->nullable()->comment('Lần nộp gần nhất');
                $table->boolean('is_late')->default(false)->comment('Lần nộp đầu tiên sau hạn');
                $table->unsignedInteger('unconfirmed_count')->default(0)->comment('Số dòng chưa xác nhận lúc bấm nộp');
                $table->foreignUuid('returned_by')->nullable()->comment('Người trả lại hoặc mở lại')->constrained('users')->restrictOnDelete();
                $table->timestamp('returned_at')->nullable();
                $table->string('return_reason', 500)->nullable()->comment('Lý do trả lại hoặc mở lại');
                $table->boolean('is_self_reopened')->default(false)->comment('Đơn vị tự mở lại, không phải bị trả');
                $table->foreignUuid('accepted_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('accepted_at')->nullable();
                $table->timestamps();
                $table->unique(['period_id', 'stream', 'scope_key']);
            });
        }
        foreach (self::CHECKS as $name => $condition) {
            DB::statement("ALTER TABLE period_submissions DROP CONSTRAINT IF EXISTS {$name}");
            DB::statement("ALTER TABLE period_submissions ADD CONSTRAINT {$name} CHECK ({$condition})");
        }
        foreach (['INSERT' => 'NEW.period_id', 'UPDATE' => 'OLD.period_id, NEW.period_id', 'DELETE' => 'OLD.period_id'] as $event => $ids) {
            $name = 'period_submissions_closed_' . strtolower($event);
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
            DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON period_submissions FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM reporting_periods p WHERE p.id IN ({$ids}) AND p.status = 'da_chot' AND p.code NOT LIKE 'MOCK-%' LOCK IN SHARE MODE) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ky bao cao da chot, khong duoc them, sua hoac xoa so lieu.'; END IF; END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('period_submissions');
        Schema::table('reporting_periods', fn (Blueprint $table) => $table->dropColumn('due_on'));
    }
};
