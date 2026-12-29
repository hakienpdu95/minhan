<?php

namespace App\Models;

use App\Enums\DataCategory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ConsentScope extends Model
{
    use HasUuids;

    protected $fillable = ['data_category', 'is_allowed'];

    protected function casts(): array
    {
        return ['data_category' => DataCategory::class, 'is_allowed' => 'boolean'];
    }
}
