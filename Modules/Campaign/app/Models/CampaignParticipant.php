<?php

namespace Modules\Campaign\Models;

use App\Models\Person;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Campaign\Enums\ParticipantStatus;

class CampaignParticipant extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $fillable = [
        'campaign_id',
        'person_id',
        'target_position_id',
        'status',
        'invited_at',
        'responded_at',
        'completed_at',
        'consented_at',
        'consent_version',
    ];

    protected function casts(): array
    {
        return [
            'status'       => ParticipantStatus::class,
            'invited_at'   => 'datetime',
            'responded_at' => 'datetime',
            'completed_at' => 'datetime',
            'consented_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PilotCampaign::class, 'campaign_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function hasConsented(): bool
    {
        return $this->consented_at !== null;
    }
}
