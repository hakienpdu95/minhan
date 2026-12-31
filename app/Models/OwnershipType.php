<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Loại hình sở hữu của tổ chức. Danh mục sửa được theo địa phương; nguồn ban đầu: datafiles/ownership_types.json. */
class OwnershipType extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'name', 'parent_group', 'is_active', 'order_column'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
