<?php

namespace Modules\RoleProfile\Models;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\RoleProfile\Enums\RoleProfileStatus;

class RoleProfile extends Model
{
    use HasUuids;

    use SoftDeletes;

    protected $table = 'role_profiles';

    protected $fillable = [
        'organization_id',
        'job_position_id',
        'version',
        'status',
        'effective_from',
        'effective_to',
        'target_output',
        'responsibility_scope',
        'review_cycle_months',
        'approver_id',
    ];

    protected function casts(): array
    {
        return [
            'status'              => RoleProfileStatus::class,
            'effective_from'      => 'datetime',
            'effective_to'        => 'datetime',
            'review_cycle_months' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function jobPosition(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(RoleProfileTask::class);
    }

    public function competencies(): HasMany
    {
        return $this->hasMany(RoleProfileCompetency::class);
    }
}
