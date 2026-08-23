<?php

namespace Modules\Campaign\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\Campaign\Models\PilotCampaign;

class CampaignPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::CAMPAIGN_MANAGE->value) || $user->can(P::CAMPAIGN_MANAGE_OWN->value);
    }

    public function view(User $user, PilotCampaign $campaign): bool
    {
        if ($user->can(P::CAMPAIGN_MANAGE->value)) {
            return true;
        }

        return $user->can(P::CAMPAIGN_MANAGE_OWN->value)
            && $campaign->organization_id === $user->current_organization_id;
    }

    public function create(User $user): bool
    {
        return $user->can(P::CAMPAIGN_MANAGE->value) || $user->can(P::CAMPAIGN_MANAGE_OWN->value);
    }

    public function update(User $user, PilotCampaign $campaign): bool
    {
        return $this->view($user, $campaign);
    }

    public function delete(User $user, PilotCampaign $campaign): bool
    {
        return $this->view($user, $campaign);
    }
}
