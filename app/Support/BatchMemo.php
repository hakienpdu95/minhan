<?php

namespace App\Support;

use Closure;

/**
 * Nhớ kết quả đọc lặp lại trong một lượt ghi hàng loạt (danh mục, kỳ, người, đồng ý), để ghi 500 dòng không phải hỏi CSDL cùng một câu 500 lần.
 * Chỉ bật bên trong một giao dịch: mọi câu đọc trong đó vốn đã thấy cùng một bản chụp dữ liệu, nên nhớ lại không đổi kết quả kiểm tra.
 * Ngoài during() thì luôn đọc thẳng.
 */
final class BatchMemo
{
    /** @var array<string, mixed>|null null = không trong lượt nào */
    private static ?array $kept = null;

    public static function during(Closure $action): mixed
    {
        $outer      = self::$kept;
        self::$kept = [];
        try {
            return $action();
        } finally {
            self::$kept = $outer;
        }
    }

    public static function get(string $key, Closure $read): mixed
    {
        if (self::$kept === null) {
            return $read();
        }

        return array_key_exists($key, self::$kept) ? self::$kept[$key] : self::$kept[$key] = $read();
    }

    /** Nạp trước cho cả lượt bằng một câu truy vấn. @param array<string, mixed> $values */
    public static function prime(array $values): void
    {
        if (self::$kept !== null) {
            self::$kept = $values + self::$kept;
        }
    }
}
