<?php

namespace App\Http\Controllers\Backend\Concerns;

use Illuminate\Contracts\Database\Query\Builder;

/** Tìm, sắp xếp và số dòng mỗi trang cho bảng danh sách (resources/js/pages/list-table.js). Giá trị lạ thì bỏ qua. */
trait ListsRecords
{
    /** Chuỗi tìm kiếm đã sẵn dấu % hai đầu, hoặc null. */
    private function term(): ?string
    {
        $q = request()->query('q');

        return is_string($q) && trim($q) !== '' ? '%' . addcslashes(mb_substr(trim($q), 0, 100), '%_\\') . '%' : null;
    }

    /** @param  array<string, string|Builder>  $columns  khóa trên đường dẫn => cột hoặc truy vấn con */
    private function sorted(Builder $query, array $columns): Builder
    {
        $sort = request()->query('sort');

        return is_string($sort) && isset($columns[$sort]) ? $query->orderBy($columns[$sort], request()->query('dir') === 'desc' ? 'desc' : 'asc') : $query;
    }

    private function perPage(int $default = 25): int
    {
        $size = (int) request()->query('size');

        return in_array($size, [10, 25, 50], true) ? $size : $default;
    }
}
