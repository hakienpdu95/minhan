<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\CompetencyFramework\Enums\ProficiencyScale;

class ProficiencyLevel extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'competency_version_id',
        'level_value',
        'level_code',
        'general_behavior',
        'autonomy_responsibility',
    ];

    protected function casts(): array
    {
        return [
            'level_value' => 'integer',
        ];
    }

    public function label(): string
    {
        return ProficiencyScale::text($this->level_value);
    }

    public function competencyVersion(): BelongsTo
    {
        return $this->belongsTo(CompetencyVersion::class);
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(Criterion::class, 'proficiency_level_id')->orderBy('sort_order');
    }
}
