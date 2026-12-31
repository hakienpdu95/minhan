<?php

namespace App\Support;

use App\Models\User;
use RuntimeException;

/** Tài khoản và dữ liệu mẫu: mật khẩu ai cũng biết, nên không được có mặt trên môi trường thật. */
final class DemoData
{
    public const DOMAIN = '@demo.test';

    /** 10 tài khoản mẫu theo vai trò (UserSeeder và sample:training-exchange). Tài khoản của lệnh sample:core-twin bắt đầu bằng "mau-". */
    public const ACCOUNTS = [
        'individual', 'org_manager', 'training_center', 'assessor', 'business_admin', 'admin', 'regulator', 'ai_agent', 'training_center1', 'training_center2',
    ];

    /** Chép CSDL có tài khoản mẫu lên production thì vẫn không đăng nhập được, dù trạng thái đang hoạt động. */
    public static function blocksLogin(User $user): bool
    {
        return app()->isProduction() && str_ends_with(mb_strtolower($user->email), self::DOMAIN);
    }

    public static function refuseInProduction(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Không nạp dữ liệu mẫu vào môi trường production.');
        }
    }
}
