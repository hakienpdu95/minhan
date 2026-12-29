<?php

namespace Modules\RoleProfile\Models;

use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Enums\JobPositionStatus;

class JobPosition extends Model
{
    use HasUuids;

    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'job_category_id',
        'code',
        'name',
        'sector_type',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status'      => JobPositionStatus::class,
            'sector_type' => JobPositionSectorType::class,
        ];
    }

    /** Bỏ các vị trí mẫu cũ gắn nhóm nghề cấp 1-3: chúng chồng lên nghề cấp 4-5 nên gây đếm trùng. */
    public function scopeAssignable(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->whereNull('job_category_id')
            ->orWhereHas('jobCategory', fn ($c) => $c->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)));
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class);
    }

    public function roleProfiles(): HasMany
    {
        return $this->hasMany(RoleProfile::class);
    }

    public function isGlobal(): bool
    {
        return $this->organization_id === null;
    }
}
