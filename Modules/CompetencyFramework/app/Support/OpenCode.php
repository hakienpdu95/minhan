<?php

namespace Modules\CompetencyFramework\Support;

/**
 * Mã bất biến của Bộ chuẩn (BC-) và Kỹ năng (KN-), dùng chung giữa các tỉnh.
 *
 * Mã không mang ý nghĩa: không có mã tỉnh, số nhóm hay số thứ tự, nên đổi nhóm hoặc đổi tên không phải đổi mã.
 * Mã ngẫu nhiên để hai nơi cùng cấp mã độc lập không trùng nhau. Mã người dùng đọc (PT-1.01…) nằm ở cột code, ref_code.
 */
final class OpenCode
{
    public const STANDARD = 'BC';

    public const SKILL = 'KN';

    /** Bỏ I, L, O, U để đọc và gõ lại không nhầm. */
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private const LENGTH = 8;

    public static function random(string $type): string
    {
        return self::encode($type, random_bytes(self::LENGTH));
    }

    /** Cùng một hạt giống luôn ra cùng mã, để danh mục nguồn có mã giống nhau trên mọi máy. */
    public static function from(string $type, string $seed): string
    {
        return self::encode($type, hash('sha256', $seed, true));
    }

    public static function isValid(string $type, string $code): bool
    {
        return preg_match('/^' . $type . '-[' . self::ALPHABET . ']{' . self::LENGTH . '}$/D', $code) === 1;
    }

    private static function encode(string $type, string $bytes): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[ord($bytes[$i]) & 31];
        }

        return "{$type}-{$code}";
    }
}
