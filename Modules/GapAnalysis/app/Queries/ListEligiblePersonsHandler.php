<?php

namespace Modules\GapAnalysis\Queries;

use App\Models\Membership;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use App\Support\TwinConsent;
use Illuminate\Support\Collection;

class ListEligiblePersonsHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListEligiblePersonsQuery $query */

        // Chỉ mời chọn người còn đồng ý với đúng đơn vị đó: chọn người khác cũng bị từ chối khi chạy.
        return TwinConsent::limit(Membership::query(), 'memberships.person_id', 'memberships.organization_id')
            ->activeNow()
            ->when($query->organizationId !== null, fn ($q) => $q->where('organization_id', $query->organizationId))
            ->with('person')
            ->get()
            ->unique('person_id')
            ->map(fn (Membership $m) => [
                'person_id' => $m->person_id,
                'name'      => $m->person->full_name,
            ])
            ->values();
    }
}
