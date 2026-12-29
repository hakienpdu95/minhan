<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Bảng nối do migration:generate sinh luôn có khóa chính uuid, nên pivot phải tự sinh id. */
class UuidPivot extends Pivot
{
    use HasUuids;
}
