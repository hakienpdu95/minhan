<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IndustrySector extends Model
{
    use HasUuids;

    /** Cấp đủ chi tiết để gán cho tổ chức (cấp 4 là cấp dùng khi đăng ký doanh nghiệp). */
    public const ASSIGNABLE_LEVELS = [4, 5];

    protected $table = 'industry_sectors';

    protected $fillable = [
        'code',
        'name',
        'level',
        'parent_id',
        'is_active',
    ];

    public function scopeAssignable(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereIn('level', self::ASSIGNABLE_LEVELS);
    }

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