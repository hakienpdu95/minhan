<?php

namespace App\Support;

/** Mật khẩu từng ghi trong mã nguồn hoặc dùng cho tài khoản mẫu. Ai đọc mã nguồn cũng biết, nên không được dùng trên production. */
final class DefaultPassword
{
    /** SHA-256, để không phải ghi lại mật khẩu ở đây. */
    private const KNOWN = [
        '6cf0ea55e5fd5e692e007b16339a83f4319370cdb8b6193c1630820119cbba50', // hai tài khoản super-admin do seeder cũ tạo
        '5e884898da28047151d0e56f8dc6292773603d0d6aabbdd62a11ef721d1542d8', // tài khoản mẫu
    ];

    public static function matches(string $password): bool
    {
        return in_array(hash('sha256', $password), self::KNOWN, true);
    }
}
