<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ward extends Model
{
    use HasUuids;

    use SoftDeletes;

    protected $fillable = [
        'name', 'ward_code', 'place_type', 'province_code', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function areaClassifications(): HasMany
    {
        return $this->hasMany(AreaClassification::class, 'ward_code', 'ward_code');
    }

    /** Tên kèm tỉnh; xã ở các tỉnh khác nhau có thể trùng tên. Cần nạp sẵn quan hệ province. */
    public function fullName(): string
    {
        return $this->province ? "{$this->name}, {$this->province->name}" : $this->name;
    }

    /** Câu báo lỗi khi tỉnh và xã người dùng ghi không khớp, hoặc null nếu dùng được. */
    public static function provinceProblem(?string $provinceCode, ?string $wardCode): ?string
    {
        if (blank($provinceCode)) {
            return null;
        }
        if (blank($wardCode)) {
            // Tỉnh đang triển khai được chọn sẵn nên để trống xã là chưa có thông tin; tỉnh khác thì là chọn dở.
            return $provinceCode === config('reporting.province_code') ? null : 'Đã chọn tỉnh thì phải chọn cả xã, phường.';
        }

        return self::where('ward_code', $wardCode)->where('province_code', $provinceCode)->exists() ? null : 'Xã, phường không thuộc tỉnh, thành phố đã chọn.';
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'province_code', 'province_code');
    }
}
