<?php

namespace Modules\RoleProfile\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyVersion;

class RoleProfileCompetency extends Model
{
    use HasUuids;

    protected $fillable = [
        'role_profile_id',
        'competency_id',
        'competency_label',
        'min_level',
        'target_level',
        'is_mandatory',
    ];

    protected function casts(): array
    {
        return [
            'min_level'    => 'integer',
            'target_level' => 'integer',
            'is_mandatory' => 'boolean',
        ];
    }

    /** "Thực hành đến Thành thạo" */
    public function levelRange(): string
    {
        return ProficiencyScale::range("{$this->min_level} đến {$this->target_level}");
    }

    /**
     * Mô tả riêng của Bộ chuẩn cho mức tối thiểu và mục tiêu (hoặc cho cả 5 mức); trống khi khung chỉ chép mô tả chung của thang 5 mức.
     *
     * @return array<int, string> mức => mô tả
     */
    public function ownLevelTexts(bool $all = false): array
    {
        return $this->currentVersion()?->proficiencyLevels->when(! $all, fn ($levels) => $levels->whereIn('level_value', [$this->min_level, $this->target_level]))
            ->reject(fn ($level) => $level->general_behavior === ProficiencyScale::tryFrom($level->level_value)?->defaults()['behavior'])
            ->pluck('general_behavior', 'level_value')->all() ?? [];
    }

    /** Phiên bản Bộ chuẩn đang dùng: bản đang hiệu lực, chưa có thì bản mới nhất. */
    public function currentVersion(): ?CompetencyVersion
    {
        $versions = $this->competency?->versions->sortByDesc('created_at');

        return $versions?->firstWhere('status', 'active') ?? $versions?->first();
    }

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class);
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class, 'competency_id');
    }
}
