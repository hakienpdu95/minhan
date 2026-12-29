<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHECK = 'recruitment_demands_two_people';

    public function up(): void
    {
        if (! Schema::hasTable('recruitment_demands')) {
            return;
        }

        if (! Schema::hasColumn('recruitment_demands', 'entered_by')) {
            Schema::table('recruitment_demands', function (Blueprint $table) {
                $table->foreignUuid('entered_by')->nullable()->after('status')->comment('Người nhập hoặc sửa số lượng gần nhất (null = nạp bằng lệnh)')
                    ->constrained('users')->restrictOnDelete();
            });
        }

        // SQLite không thêm được CHECK vào bảng có sẵn; ở đó chỉ còn lớp chặn trong model.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE recruitment_demands DROP CONSTRAINT IF EXISTS ' . self::CHECK);
            DB::statement('ALTER TABLE recruitment_demands ADD CONSTRAINT ' . self::CHECK
                . ' CHECK (entered_by IS NULL OR confirmed_by IS NULL OR entered_by <> confirmed_by)');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('recruitment_demands') || ! Schema::hasColumn('recruitment_demands', 'entered_by')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE recruitment_demands DROP CONSTRAINT IF EXISTS ' . self::CHECK);
        }
        Schema::table('recruitment_demands', function (Blueprint $table) {
            $table->dropForeign(['entered_by']);
            $table->dropColumn('entered_by');
        });
    }
};
