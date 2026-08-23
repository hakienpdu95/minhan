<?php

namespace Modules\GapAnalysis\Models;

use App\Models\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Campaign\Models\PilotCampaign;
use Modules\GapAnalysis\Enums\GapAnalysisStatus;
use Modules\RoleProfile\Models\RoleProfile;

class GapAnalysis extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'person_id',
        'role_profile_id',
        'campaign_id',
        'analyzed_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'analyzed_at' => 'datetime',
            'status'      => GapAnalysisStatus::class,
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PilotCampaign::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(GapAnalysisItem::class);
    }
}
