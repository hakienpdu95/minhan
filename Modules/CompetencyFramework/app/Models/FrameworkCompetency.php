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
        'sort_order',
    ];

    public function framework(): BelongsTo
    {
        return $this->belongsTo(CompetencyFramework::class, 'framework_version_id');
    }

    public function competencyVersion(): BelongsTo
    {
        return $this->belongsTo(CompetencyVersion::class);
    }
}
