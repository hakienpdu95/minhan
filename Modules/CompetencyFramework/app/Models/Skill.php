<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CompetencyFramework\Support\OpenCode;

/** Kỹ năng thuộc một Bộ chuẩn. Dòng này chỉ giữ mã; tên và mô tả theo từng phiên bản nằm ở SkillVersion. */
class Skill extends Model
{
    use HasUuids;

    protected $fillable = ['competency_id', 'open_code', 'ref_code'];

    protected static function booted(): void
    {
        static::creating(fn (self $skill) => $skill->open_code ??= OpenCode::random(OpenCode::SKILL));
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(SkillVersion::class);
    }
}
