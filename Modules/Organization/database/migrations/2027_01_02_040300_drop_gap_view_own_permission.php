<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/** Quyền xem phân tích khoảng cách của bản thân không còn mở trang nào: kết quả của mình xem ở "Bản sao số của tôi" (twin.view). */
return new class extends Migration
{
    private const NAME = 'gap_dev.view_own';

    /** Các vai trò đang giữ quyền lúc gỡ, để khôi phục khi quay lui. */
    private const ROLES = ['individual', 'manager', 'owner', 'admin'];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        $ids = DB::table('permissions')->where('name', self::NAME)->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->insertOrIgnore(['name' => self::NAME, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('permissions')->where('name', self::NAME)->value('id');
        DB::table('role_has_permissions')->insertOrIgnore(DB::table('roles')->whereNull('organization_id')->whereIn('name', self::ROLES)->pluck('id')->map(fn ($role) => ['permission_id' => $id, 'role_id' => $role])->all());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
