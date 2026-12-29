<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Số lượng phải dương; đã xác nhận thì phải có người và thời điểm xác nhận. */
return new class extends Migration
{
    private const CHECKS = [
        ['recruitment_demands', 'recruitment_demands_quantity_positive', "quantity > 0"],
        ['recruitment_demands', 'recruitment_demands_confirmation', "status <> 'da_xac_nhan' OR (confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL)"],
    ];

    public function up(): void
    {
        // SQLite không thêm được CHECK vào bảng có sẵn; ở đó chỉ còn lớp chặn trong model.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::CHECKS as [$table, $name, $condition]) {
            if (Schema::hasTable($table)) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::CHECKS as [$table, $name]) {
            if (Schema::hasTable($table)) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$name}");
            }
        }
    }
};
