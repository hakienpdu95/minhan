<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fix: migration cũ 2026_06_03_000007_alter_users_add_branch_department.php
 * (rename department -> department_legacy) và migration generated
 * ..._000269_add_organization_id_and_department_..._to_users_table.php (guarded
 * add-if-missing) đã thực thi KHÔNG đúng thứ tự thời gian thực tế trên môi
 * trường này — 000269 chạy lúc `department` còn tồn tại nên no-op, rồi migration
 * rename chạy sau xoá mất cột. Cả 2 đã bị đánh dấu "Ran" trong bảng `migrations`
 * nên `php artisan migrate` không tự phát hiện lại. User model ($fillable,
 * getActivitylogOptions()->logOnly()) vẫn tham chiếu `department` (không phải
 * department_legacy/department_id) -> MissingAttributeException khi
 * LogsActivity đọc thuộc tính này lúc save().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'department')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('department', 50)->nullable()->index()
                    ->after('organization_id')
                    ->comment('Phòng ban: hr, sales, ops, marketing');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'department')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('department');
            });
        }
    }
};
