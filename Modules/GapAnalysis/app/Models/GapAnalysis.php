<?php

namespace Modules\GapAnalysis\Models;

use App\Models\Concerns\FollowsSyntheticOrigin;
use App\Models\Person;
use App\Support\TwinConsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\GapAnalysis\Enums\GapAnalysisStatus;
use Modules\RoleProfile\Models\RoleProfile;

class GapAnalysis extends Model
{
    use FollowsSyntheticOrigin;
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'person_id',
        'role_profile_id',
        'analyzed_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'analyzed_at' => 'datetime',
            'status'      => GapAnalysisStatus::class,
            'is_synthetic' => 'boolean',
        ];
    }

    /** Đơn vị của phân tích là đơn vị của hồ sơ vị trí. */
    protected function syntheticOrigin(): array
    {
        return [$this->person_id, RoleProfile::withTrashed()->whereKey($this->role_profile_id)->value('organization_id')];
    }

    public function scopeConsented(Builder $query): void
    {
        $query->whereHas('roleProfile', fn (Builder $profile) => TwinConsent::limit($profile, 'gap_analyses.person_id', 'role_profiles.organization_id'));
    }

    public function hasConsent(): bool
    {
        return TwinConsent::allows($this->person_id, $this->roleProfile->organization_id);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(GapAnalysisItem::class);
    }
}
