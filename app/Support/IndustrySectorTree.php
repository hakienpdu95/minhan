<?php

namespace App\Support;

/**
 * Kiểm tra tính toàn vẹn của cây ngành kinh tế (QĐ 36/2025/QĐ-TTg) trước khi nạp vào DB.
 * Cây khuyết cấp trung gian sẽ làm hụt số liệu khi tổng hợp theo cấp 2-4.
 */
class IndustrySectorTree
{
    private const CODE_PATTERNS = [
        1 => '/^[A-Z]$/',
        2 => '/^\d{2}$/',
        3 => '/^\d{3}$/',
        4 => '/^\d{4}$/',
        5 => '/^\d{5}$/',
    ];

    /**
     * @param  array<int, array{code: string, name: string, level: int, parent_code: ?string}>  $sectors
     * @return list<string> danh sách lỗi, rỗng nếu cây hợp lệ
     */
    public static function errors(array $sectors): array
    {
        $errors = [];
        $levels = [];

        foreach ($sectors as $sector) {
            $code  = (string) ($sector['code'] ?? '');
            $level = $sector['level'] ?? null;

            if (isset($levels[$code])) {
                $errors[] = "Mã {$code} bị trùng.";
            }
            if (! isset(self::CODE_PATTERNS[$level]) || ! preg_match(self::CODE_PATTERNS[$level], $code)) {
                $errors[] = "Mã '{$code}' sai định dạng của cấp {$level}.";
            }
            if (trim((string) ($sector['name'] ?? '')) === '') {
                $errors[] = "Mã {$code} thiếu tên.";
            }

            $levels[$code] = $level;
        }

        $hasChildren = [];

        foreach ($sectors as $sector) {
            $code   = (string) ($sector['code'] ?? '');
            $level  = $sector['level'] ?? null;
            $parent = $sector['parent_code'] ?? null;

            if ($level === 1) {
                if ($parent !== null) {
                    $errors[] = "Mã {$code} cấp 1 không được có mã cha.";
                }
                continue;
            }

            if ($parent === null || ! isset($levels[$parent])) {
                $errors[] = "Mã {$code} thiếu mã cha.";
                continue;
            }

            $hasChildren[$parent] = true;

            if ($levels[$parent] !== $level - 1) {
                $errors[] = "Mã {$code} cấp {$level} nhảy cấp: cha {$parent} ở cấp {$levels[$parent]}.";
            } elseif ($level > 2 && ! str_starts_with($code, (string) $parent)) {
                $errors[] = "Mã {$code} không bắt đầu bằng mã cha {$parent}.";
            }
        }

        foreach ($levels as $code => $level) {
            if ($level < 5 && ! isset($hasChildren[$code])) {
                $errors[] = "Mã {$code} cấp {$level} không có ngành cấp dưới.";
            }
        }

        return $errors;
    }
}
