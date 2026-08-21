<?php

namespace Modules\Campaign\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Campaign\Data\UpdateCampaignData;
use Modules\Campaign\Models\PilotCampaign;

class UpdateCampaignAction
{
    use AsAction;

    public function handle(PilotCampaign $campaign, UpdateCampaignData $data): PilotCampaign
    {
        $campaign->update([
            'name'        => $data->name,
            'description' => $data->description,
            'start_date'  => $data->start_date,
            'end_date'    => $data->end_date,
            'status'      => $data->status->value,
        ]);

        return $campaign;
    }
}
