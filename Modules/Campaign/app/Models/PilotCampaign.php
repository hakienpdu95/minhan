<?php

namespace Modules\Campaign\Models;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Campaign\Enums\CampaignStatus;

class PilotCampaign extends Model
{
    use HasUuids;

    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'created_by',
        'name',
        'description',
        'start_date',
        'end_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date'   => 'date',
            'status'     => CampaignStatus::class,
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targetPositions(): HasMany
    {
        return $this->hasMany(CampaignTargetPosition::class, 'campaign_id');
    }

    public function eligibilityRules(): HasMany
    {
        return $this->hasMany(CampaignEligibilityRule::class, 'campaign_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(CampaignParticipant::class, 'campaign_id');
    }

    public function isSystemWide(): bool
    {
        return $this->organization_id === null;
    }
}
