<?php

namespace Modules\Organization\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\Campaign\Models\PilotCampaign;
use Modules\Organization\Models\Organization;

class GetOrganizationHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Organization
    {
        /** @var GetOrganizationQuery $query */
        $organization = $query->organization;

        $organization->loadCount('members')->load(['province', 'ward', 'parent', 'industrySector', 'industrialZone']);

        $organization->setRelation(
            'latestMembers',
            $organization->members()->with('user')->latest()->limit($query->membersLimit)->get()
        );

        $organization->setRelation(
            'recentCampaigns',
            PilotCampaign::where('organization_id', $organization->id)->latest()->limit(5)->get()
        );

        return $organization;
    }
}
