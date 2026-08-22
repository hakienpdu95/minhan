<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProficiencyLevel extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'competency_id',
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

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class, 'competency_id');
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(Criterion::class, 'proficiency_level_id')->orderBy('sort_order');
    }
}
