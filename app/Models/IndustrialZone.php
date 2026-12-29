<?php

namespace App\Models;

use App\Enums\IndustrialZoneType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class IndustrialZone extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'name', 'zone_type', 'province_code', 'area_ha', 'legal_basis', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'zone_type' => IndustrialZoneType::class,
            'area_ha'   => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'province_code', 'province_code');
    }

    public function wards(): BelongsToMany
    {
        return $this->belongsToMany(Ward::class, 'industrial_zone_wards', 'industrial_zone_id', 'ward_code', 'id', 'ward_code')
            ->using(UuidPivot::class)->withTimestamps();
    }
}
