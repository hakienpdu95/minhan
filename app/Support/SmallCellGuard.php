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

    /**
     * Bảng có dòng tổng, mỗi dòng gồm nhiều ô đếm người và chỉ hiện hoặc ẩn cả dòng. Dòng có ô từ 1 tới dưới ngưỡng bị ẩn; ẩn thêm dòng khác
     * cho tới khi tổng trừ các dòng đang hiện là số gộp của ít nhất hai dòng và không ô nào dưới ngưỡng. Tổng tự nó có ô nhỏ thì ẩn hết.
     *
     * @param  array<array-key, array<string, int>>  $rows  các dòng phải có cùng bộ ô
     * @return array{total: bool, rows: list<array-key>} tổng có được hiện không, và khóa các dòng được hiện
     */
    public static function protectRows(array $rows, int $min): array
    {
        $sum   = fn (array $set) => array_reduce($set, fn (array $all, array $row) => array_map(fn ($key) => ($all[$key] ?? 0) + $row[$key], array_combine(array_keys($row), array_keys($row))), []);
        $small = fn (array $cells) => array_filter($cells, fn (int $n) => $n > 0 && $n < $min) !== [];
        if ($rows === [] || $small($sum($rows))) {
            return ['total' => false, 'rows' => []];
        }
        $hidden = array_filter($rows, $small);
        $rest   = array_diff_key($rows, $hidden);
        uasort($rest, fn (array $a, array $b) => array_sum($a) <=> array_sum($b));
        while ($hidden !== [] && $rest !== [] && (count($hidden) < 2 || $small($sum($hidden)))) {
            $key          = array_key_first($rest);
            $hidden[$key] = $rest[$key];
            unset($rest[$key]);
        }

        return ['total' => true, 'rows' => array_keys($rest)];
    }
}
