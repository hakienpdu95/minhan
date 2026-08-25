<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AcademicMajor extends Model
{
    use HasUuids;

    protected $fillable = [
        'order_column',
        'code',
        'name',
        'education_level',
        'major_level',
        'effective_info',
        'note',
        'is_active',
    ];
}