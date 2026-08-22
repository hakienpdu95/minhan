<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompetencyDomain extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'framework_id',
        'code',
        'name',
        'focus_area',
    ];

    public function framework(): BelongsTo
    {
        return $this->belongsTo(CompetencyFramework::class, 'framework_id');
    }

    public function competencies(): HasMany
    {
        return $this->hasMany(Competency::class, 'domain_id');
    }
}
