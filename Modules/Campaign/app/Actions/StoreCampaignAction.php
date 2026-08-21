<?php

namespace Modules\Campaign\Actions;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Campaign\Data\StoreCampaignData;
use Modules\Campaign\Models\PilotCampaign;

class StoreCampaignAction
{
    use AsAction;

    public function handle(User $actor, StoreCampaignData $data): PilotCampaign
    {
        $organizationId = $actor->can(P::CAMPAIGN_MANAGE->value)
            ? $data->organization_id
            : $actor->organization_id;

        return PilotCampaign::create([
            'organization_id' => $organizationId,
            'created_by'      => $actor->id,
            'name'            => $data->name,
            'description'     => $data->description,
            'start_date'      => $data->start_date,
            'end_date'        => $data->end_date,
            'status'          => $data->status->value,
        ]);
    }
}
