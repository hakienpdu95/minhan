<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;

class CompetencyFramework extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'version',
        'status',
        'effective_from',
        'effective_to',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'status'         => CompetencyFrameworkStatus::class,
            'effective_from' => 'datetime',
            'effective_to'   => 'datetime',
        ];
    }

    public function frameworkCompetencies(): HasMany
    {
        return $this->hasMany(FrameworkCompetency::class, 'framework_version_id');
    }
}
