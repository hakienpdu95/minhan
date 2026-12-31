<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Đính chính số tổng hợp của kỳ đã chốt: hai người, bản đóng băng giữ nguyên, duyệt xong thì CSDL khóa. */
return new class extends Migration
{
    private const CHECKS = [
        'period_corrections' => [
            'period_corrections_status'     => "status IN ('nhap', 'cho_duyet', 'da_duyet')",
            'period_corrections_two_people' => 'approved_by IS NULL OR approved_by <> created_by',
            'period_corrections_approval'   => "status <> 'da_duyet' OR (approved_by IS NOT NULL AND approved_at IS NOT NULL)",
        ],
        'period_correction_items' => ['period_correction_items_positive' => 'original_value >= 0 AND corrected_value >= 0 AND corrected_value <> original_value'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('period_corrections')) {
            Schema::create('period_corrections', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('period_id')->constrained('reporting_periods')->restrictOnDelete();
                $table->unsignedSmallInteger('number')->comment('Số thứ tự trong kỳ');
                $table->string('status', 20)->default('nhap')->index()->comment('nhap/cho_duyet/da_duyet');
                $table->string('reason', 1000)->comment('Lý do đính chính');
                $table->string('reference')->nullable()->comment('Văn bản kèm theo');
                $table->json('merge_ids')->nullable()->comment('Các lần gộp người được bản này xử lý');
                $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->string('returned_reason', 500)->nullable()->comment('Lý do trả lại gần nhất');
                $table->foreignUuid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->unique(['period_id', 'number']);
            });
        }
        if (! Schema::hasTable('period_correction_items')) {
            Schema::create('period_correction_items', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('correction_id')->constrained('period_corrections')->restrictOnDelete();
                $table->string('scope_key', 36)->comment('province hoặc id tổ chức, như bản đóng băng');
                $table->string('dimension', 20);
                $table->string('item_key', 64);
                $table->string('metric', 20);
                $table->decimal('original_value', 18, 4)->comment('Số gốc lúc chốt, hệ thống tự lấy');
                $table->decimal('corrected_value', 18, 4)->comment('Số đúng');
                $table->string('evidence_ref')->comment('Căn cứ của số đúng');
                $table->timestamps();
                $table->unique(['correction_id', 'scope_key', 'dimension', 'item_key', 'metric'], 'period_correction_items_unique');
            });
        }
        foreach (self::CHECKS as $table => $checks) {
            foreach ($checks as $name => $condition) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }

        // Kỳ giả lập MOCK-* được miễn để gỡ được dữ liệu mẫu, như các trigger khóa kỳ.
        $mock = "(SELECT 1 FROM reporting_periods p WHERE p.id = OLD.period_id AND p.code NOT LIKE 'MOCK-%')";
        foreach (['UPDATE', 'DELETE'] as $event) {
            $this->trigger('period_corrections', $event, "OLD.status = 'da_duyet' AND EXISTS {$mock}");
        }
        foreach (['INSERT' => 'NEW.correction_id', 'UPDATE' => 'OLD.correction_id, NEW.correction_id', 'DELETE' => 'OLD.correction_id'] as $event => $ids) {
            $this->trigger('period_correction_items', $event, "EXISTS (SELECT 1 FROM period_corrections c JOIN reporting_periods p ON p.id = c.period_id
                WHERE c.id IN ({$ids}) AND c.status = 'da_duyet' AND p.code NOT LIKE 'MOCK-%' LOCK IN SHARE MODE)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('period_correction_items');
        Schema::dropIfExists('period_corrections');
    }

    private function trigger(string $table, string $event, string $condition): void
    {
        $name = "{$table}_approved_" . strtolower($event);
        DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW BEGIN
            IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ban dinh chinh da duyet, khong duoc sua hoac xoa.'; END IF; END");
    }
};
