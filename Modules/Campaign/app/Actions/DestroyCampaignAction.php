<?php

namespace Modules\Campaign\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Campaign\Models\PilotCampaign;

class DestroyCampaignAction
{
    use AsAction;

    public function handle(PilotCampaign $campaign): string
    {
        $name = $campaign->name;
        $campaign->delete();

        return $name;
    }
}
