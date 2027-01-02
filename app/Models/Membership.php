<?php

namespace App\Models;

use Modules\RoleProfile\Models\JobPosition;
use App\Enums\MembershipStatus;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\Models\Role;

class Membership extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'person_id',
        'organization_id',
        'role_id',
        'position_id',
        'effective_from',
        'effective_to',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'datetime',
            'effective_to'   => 'datetime',
            'status'         => MembershipStatus::class,
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class, 'position_id')->withTrashed();
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function hrDetail(): HasOne
    {
        return $this->hasOne(MembershipHrDetail::class);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active
            && ($this->effective_to === null || $this->effective_to->gte(now()));
    }

    public function scopeActiveNow(Builder $query): Builder
    {
        return $query->where('status', MembershipStatus::Active->value)
            ->where(function (Builder $q) {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', now());
            });
    }
}
