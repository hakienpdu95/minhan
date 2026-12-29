<?php

namespace Modules\RoleProfile\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\RoleProfile\Enums\AdministrativeSkillLevel;

class JobCategory extends Model
{
    use HasUuids;

    use SoftDeletes;

    /** Cấp đủ chi tiết để gắn với một vị trí việc làm; cấp 1-3 chỉ là nhóm nghề để tổng hợp. */
    public const ASSIGNABLE_LEVELS = [4, 5];

    protected $fillable = [
        'parent_id',
        'level_depth',
        'code',
        'name',
        'administrative_skill_level',
    ];

    protected function casts(): array
    {
        return [
            'level_depth' => 'integer',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(JobCategory::class, 'parent_id');
    }

    public function jobPositions(): HasMany
    {
        return $this->hasMany(JobPosition::class);
    }

    public function administrativeSkillLevels(): array
    {
        return AdministrativeSkillLevel::fromCsv($this->administrative_skill_level);
    }

    public function administrativeSkillLevelShortLabel(): ?string
    {
        $levels = $this->administrativeSkillLevels();
        if (empty($levels)) {
            return null;
        }

        return 'Cấp ' . implode(', ', array_map(fn (AdministrativeSkillLevel $l) => $l->value, $levels));
    }

    public function administrativeSkillLevelDescriptions(): array
    {
        return array_map(
            fn (AdministrativeSkillLevel $l) => "Cấp độ {$l->value}: {$l->description()}",
            $this->administrativeSkillLevels(),
        );
    }

    public function administrativeSkillLevelSummary(): ?string
    {
        return match ($this->administrative_skill_level) {
            '1,2,3,4,5' => 'Nhóm quản lý/lực lượng vũ trang không áp dụng cấp độ kỹ năng đơn lẻ, bao gồm nhiều trình độ từ Cấp 1 đến Cấp 5.',
            '4,5'       => 'Yêu cầu trình độ chuẩn Quốc gia: Cấp độ 4-5 — Đại học/Sau đại học.',
            '3'         => 'Yêu cầu trình độ chuẩn Quốc gia: Cấp độ 3 — Trung cấp/Cao đẳng.',
            '2'         => 'Yêu cầu trình độ chuẩn Quốc gia: Cấp độ 2 — Sơ cấp.',
            '1'         => 'Yêu cầu trình độ chuẩn Quốc gia: Cấp độ 1 — Lao động phổ thông.',
            default     => null,
        };
    }
}
