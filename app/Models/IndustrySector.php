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
     * Ngành cấp cha
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(IndustrySector::class, 'parent_id');
    }

    /**
     * Ngành cấp con trực tiếp
     */
    public function children(): HasMany
    {
        return $this->hasMany(IndustrySector::class, 'parent_id');
    }

    /**
     * Đệ quy Eager Loading: Lấy toàn bộ cây từ cha xuống tất cả các cháu
     * Mẹo dùng: IndustrySector::with('allChildren')->whereNull('parent_id')->get();
     */
    public function allChildren(): HasMany
    {
        return $this->children()->with('allChildren');
    }
}