<?php

namespace App\Enums;

/** Kết quả xử lý một dòng khi nạp; dòng lỗi được báo bằng DomainException. */
enum ImportRowResult: string
{
    case Created   = 'rows_created';
    case Updated   = 'rows_updated';
    case Duplicate = 'rows_duplicate';
}
