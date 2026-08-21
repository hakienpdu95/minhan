<?php

namespace Modules\Campaign\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Campaign\Models\CampaignParticipant;

class ListParticipantsHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListParticipantsQuery $query */

        $q = CampaignParticipant::query()
            ->where('campaign_id', $query->campaignId)
            ->with('person.user:id,name,email')
            ->latest('invited_at');

        if ($query->status !== null && $query->status !== '') {
            $q->where('status', $query->status);
        }

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}
