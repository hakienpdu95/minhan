<?php

namespace App\Models;

use App\Enums\DataSourceType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataSource extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'name', 'source_type', 'provider', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['source_type' => DataSourceType::class, 'is_active' => 'boolean'];
    }

    public function importBatches(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }
}
