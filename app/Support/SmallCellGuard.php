<?php

namespace App\Support;

/** Ẩn các nhóm quá ít người trong một cột số liệu mà tổng của cột được công bố. */
final class SmallCellGuard
{
    /**
     * Ô từ 1 tới dưới ngưỡng bị ẩn (null). Nếu phần bị ẩn vẫn suy ra được bằng cách lấy tổng trừ các ô còn lại
     * thì ẩn thêm ô nhỏ kế tiếp. Ô bằng 0 giữ nguyên.
     *
     * @param  array<array-key, int>  $counts
     * @param  list<array-key>  $forced  ô phải ẩn vì lý do khác, dù đủ người
     * @return array<array-key, int|null>
     */
    public static function protect(array $counts, int $min, array $forced = []): array
    {
        $hidden = array_filter($counts, fn (int $n, $key) => ($n > 0 && $n < $min) || in_array($key, $forced, true), ARRAY_FILTER_USE_BOTH);
        $rest   = array_filter(array_diff_key($counts, $hidden), fn (int $n) => $n >= $min);
        asort($rest);

        while ($hidden !== [] && $rest !== [] && (count($hidden) < 2 || array_sum($hidden) < $min)) {
            $key          = array_key_first($rest);
            $hidden[$key] = $rest[$key];
            unset($rest[$key]);
        }

        return array_map(fn ($key) => array_key_exists($key, $hidden) ? null : $counts[$key], array_combine(array_keys($counts), array_keys($counts)));
    }
}
