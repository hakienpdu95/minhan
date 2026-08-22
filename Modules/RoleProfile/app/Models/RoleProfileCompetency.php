<?php

namespace Modules\RoleProfile\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CompetencyFramework\Models\Competency;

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

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class);
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class, 'competency_id');
    }
}
