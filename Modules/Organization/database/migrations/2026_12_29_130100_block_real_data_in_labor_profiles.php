<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Chặn dữ liệu thật ngay ở CSDL, kể cả khi ghi thẳng bằng SQL — xem App\Support\RealDataGate. */
return new class extends Migration
{
    public function up(): void
    {
        // SQLite không thêm được CHECK vào bảng có sẵn; ở đó chỉ còn lớp chặn trong model.
        if (Schema::hasTable('labor_profiles') && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE labor_profiles ADD CONSTRAINT labor_profiles_synthetic_only CHECK (is_synthetic = 1)');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('labor_profiles') && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE labor_profiles DROP CONSTRAINT labor_profiles_synthetic_only');
        }
    }
};
