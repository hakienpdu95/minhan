<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FrameworkCompetency extends Model
{
    use HasUuids;

    protected $fillable = [
        'framework_version_id',
        'competency_version_id',
        'required_level_id',
        'weight',
        'is_mandatory',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'weight'       => 'decimal:2',
            'is_mandatory' => 'boolean',
        ];
    }

    public function framework(): BelongsTo
    {
        return $this->belongsTo(CompetencyFramework::class, 'framework_version_id');
    }

    public function competencyVersion(): BelongsTo
    {
        return $this->belongsTo(CompetencyVersion::class);
    }

    public function requiredLevel(): BelongsTo
    {
        return $this->belongsTo(ProficiencyLevel::class, 'required_level_id');
    }
}
