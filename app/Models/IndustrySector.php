<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IndustrySector extends Model
{
    use HasUuids;

    protected $table = 'industry_sectors';

    protected $fillable = [
        'code',
        'name',
        'level',
        'parent_id',
        'is_active',
    ];

    /**
     * Lấy ngành kinh tế cấp cha
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(IndustrySector::class, 'parent_id');
    }

    /**
     * Lấy các ngành kinh tế cấp con trực tiếp
     */
    public function children(): HasMany
    {
        return $this->hasMany(IndustrySector::class, 'parent_id');
    }

    /**
     * Eager loading toàn bộ cây: Lấy danh sách con và đệ quy luôn các cháu.
     * Sử dụng: IndustrySector::with('allChildren')->whereNull('parent_id')->get();
     */
    public function allChildren(): HasMany
    {
        return $this->children()->with('allChildren');
    }
}