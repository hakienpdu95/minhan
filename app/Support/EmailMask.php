<?php

namespace App\Support;

/** Nhật ký giữ lâu và nhiều người đọc được, nên chỉ ghi email đã che: "do***@gmail.com". Cần tra đúng người thì theo mã tài khoản. */
final class EmailMask
{
    public static function of(?string $email): ?string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return $email;
        }
        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, min(2, max(0, mb_strlen($name) - 1))) . '***@' . $domain;
    }
}
