<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trước đây mọi trigger khóa kỳ bỏ qua kỳ mã MOCK-*, nên ai ghi được CSDL cũng sửa được số đã chốt của kỳ đó. Nay kỳ MOCK-* cũng bị khóa, trừ
 * khi kết nối đặt biến @minhan_sample_cleanup, việc chỉ App\Support\SamplePeriods làm và từ chối làm trên production.
 * Luật nằm ở CSDL và không phụ thuộc APP_ENV, nên chép CSDL sang máy khác vẫn khóa.
 */
return new class extends Migration
{
    private const OPEN = "/\\b(p|OLD)\\.code NOT LIKE 'MOCK-%'/";

    private const CLOSED = "/\\((p|OLD)\\.code NOT LIKE 'MOCK-%' OR @minhan_sample_cleanup IS NULL\\)/";

    public function up(): void
    {
        // Đưa về dạng gốc trước, nên chạy lại không lồng điều kiện hai lần.
        $this->rewrite(fn (string $body) => preg_replace(self::OPEN, "($1.code NOT LIKE 'MOCK-%' OR @minhan_sample_cleanup IS NULL)", $this->original($body)));
    }

    public function down(): void
    {
        $this->rewrite($this->original(...));
    }

    private function original(string $body): string
    {
        return preg_replace(self::CLOSED, "$1.code NOT LIKE 'MOCK-%'", $body);
    }

    private function rewrite(Closure $change): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $triggers = DB::select("SELECT TRIGGER_NAME name, EVENT_OBJECT_TABLE tbl, EVENT_MANIPULATION event, ACTION_STATEMENT body FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA = DATABASE() AND ACTION_TIMING = 'BEFORE' AND ACTION_STATEMENT LIKE '%MOCK-%'");
        foreach ($triggers as $trigger) {
            $body = $change($trigger->body);
            if ($body !== $trigger->body) {
                DB::unprepared("DROP TRIGGER {$trigger->name}");
                DB::unprepared("CREATE TRIGGER {$trigger->name} BEFORE {$trigger->event} ON {$trigger->tbl} FOR EACH ROW {$body}");
            }
        }
    }
};
