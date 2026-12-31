<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/** Tài khoản và dữ liệu mẫu: mật khẩu ai cũng biết, nên không được có mặt trên môi trường thật. */
final class DemoData
{
    public const DOMAIN = '@demo.test';

    /** 10 tài khoản mẫu theo vai trò (UserSeeder và sample:training-exchange). Tài khoản của lệnh sample:core-twin bắt đầu bằng "mau-". */
    public const ACCOUNTS = [
        'individual', 'org_manager', 'training_center', 'assessor', 'business_admin', 'admin', 'regulator', 'ai_agent', 'training_center1', 'training_center2',
    ];

    /** Tài khoản mẫu tạo trước khi thống nhất đuôi @demo.test (DigitalTwinAgricultureSeeder, EVMWorkflowDemoSeeder). */
    private const OLDER = ['nguyenvana@agroviet.test', 'tranthib@agroviet.test', 'levanc@agroviet.test', 'nhanvien_test@thuchocvn.com'];

    /** @return Builder<User> mọi tài khoản mẫu */
    public static function accounts(): Builder
    {
        return User::withoutGlobalScopes()->where(fn (Builder $q) => $q->where('email', 'like', '%' . self::DOMAIN)->orWhereIn('email', self::OLDER));
    }

    public static function isSample(User $user): bool
    {
        $email = mb_strtolower($user->email);

        return str_ends_with($email, self::DOMAIN) || in_array($email, self::OLDER, true);
    }

    /** Chép CSDL có tài khoản mẫu lên production thì vẫn không đăng nhập được, dù trạng thái đang hoạt động. */
    public static function blocksLogin(User $user): bool
    {
        return app()->isProduction() && self::isSample($user);
    }

    public static function refuseInProduction(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Không nạp dữ liệu mẫu vào môi trường production.');
        }
    }
}
