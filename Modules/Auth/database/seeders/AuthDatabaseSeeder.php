<?php

namespace Modules\Auth\Database\Seeders;

use App\Models\User;
use App\Support\SensitiveDataAccess;
use App\Support\SystemAdmins;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seed: tạo role super-admin và tài khoản quản trị hệ thống đầu tiên.
 *
 * super-admin:
 *  - Không thuộc bất kỳ Organization nào (organization_id = null)
 *  - Bypass Gate checks cho quyền hệ thống (xem AppServiceProvider::Gate::before)
 *  - Có tất cả permissions hiện tại, TRỪ các permission nhạy cảm (SensitiveDataAccess) —
 *    truy cập dữ liệu chuyên môn nhạy cảm phải qua luồng break-glass, không mặc nhiên có.
 *
 * Tài khoản đầu tiên: đặt SYSTEM_ADMIN_EMAIL, SYSTEM_ADMIN_PASSWORD trong .env trước khi cài, hoặc cài xong thì chạy
 * `php artisan user:create-admin <email>`. Không có mật khẩu mặc định.
 */
class AuthDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->createSuperAdminRole();
        $account = $this->createFirstAdmin();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->command?->info("  ✓ Vai trò super-admin: {$account}");
    }

    // ── Tạo role super-admin với toàn bộ permissions ──────────────────
    private function createSuperAdminRole(): void
    {
        $role = Role::firstOrCreate([
            'name'       => SystemAdmins::ROLE,
            'guard_name' => 'web',
        ]);

        // Sync toàn bộ permissions hiện có vào super-admin, trừ permission nhạy cảm
        $role->syncPermissions(
            Permission::whereNotIn('name', SensitiveDataAccess::sensitivePermissionNames())->get()
        );
    }

    /** Tài khoản đầu tiên lấy từ .env. Đã có super-admin thì không tạo thêm và không đụng tới mật khẩu. */
    private function createFirstAdmin(): string
    {
        if (User::withoutGlobalScopes()->role(SystemAdmins::ROLE)->exists()) {
            return 'đã có tài khoản, giữ nguyên.';
        }
        ['email' => $email, 'password' => $password] = config('auth.first_admin');
        if (blank($email) || blank($password)) {
            return 'CHƯA có tài khoản nào. Chạy: php artisan user:create-admin <email>';
        }
        SystemAdmins::save($email, $password);

        return "đã tạo {$email}. Hãy xóa SYSTEM_ADMIN_PASSWORD khỏi .env.";
    }
}
