<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Nội dung của một kỹ năng trong một phiên bản Bộ chuẩn. */
class SkillVersion extends Model
{
    use HasUuids;

    protected $fillable = ['competency_version_id', 'skill_id', 'name', 'definition', 'replaced_by_code', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    public function competencyVersion(): BelongsTo
    {
        return $this->belongsTo(CompetencyVersion::class);
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(Criterion::class);
    }
}
