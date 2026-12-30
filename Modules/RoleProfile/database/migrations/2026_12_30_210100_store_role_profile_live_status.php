<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** live_status chuyển từ cột tính khi đọc (VIRTUAL) sang cột lưu sẵn (STORED). Công thức và chỉ mục duy nhất giữ nguyên. */
return new class extends Migration
{
    public function up(): void
    {
        $this->rebuild('STORED');
    }

    public function down(): void
    {
        $this->rebuild('VIRTUAL');
    }

    /** Một câu lệnh duy nhất nên không có lúc nào bảng thiếu ràng buộc. */
    private function rebuild(string $kind): void
    {
        DB::statement("ALTER TABLE role_profiles DROP INDEX role_profiles_one_live_unique, DROP COLUMN live_status,
            ADD COLUMN live_status VARCHAR(20) GENERATED ALWAYS AS (IF(deleted_at IS NULL AND status IN ('draft', 'active'), status, NULL)) {$kind} AFTER status,
            ADD UNIQUE role_profiles_one_live_unique (job_position_id, organization_id, live_status)");
    }
};
