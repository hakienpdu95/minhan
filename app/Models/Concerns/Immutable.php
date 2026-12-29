<?php

namespace App\Models\Concerns;

use DomainException;

/** Bản ghi chỉ được tạo, không được sửa hay xóa. */
trait Immutable
{
    public static function bootImmutable(): void
    {
        $deny = fn () => throw new DomainException('Số liệu đã chốt không được sửa hoặc xóa.');
        static::updating($deny);
        static::deleting($deny);
    }
}
