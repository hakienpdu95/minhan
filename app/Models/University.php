<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class University extends Model
{
    use HasUuids;

    protected $table = 'universities';

    protected $fillable = [
        'code',
        'name',
        'is_active',
    ];
}